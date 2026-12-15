<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Catalog\Models\CableRoll;
use App\Modules\Catalog\Models\PriceList;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductPrice;
use App\Modules\Catalog\Models\ProductUnit;
use App\Modules\Catalog\Support\TaxLineCalculator;
use App\Modules\Catalog\Support\UnitConversionService;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Parties\Models\Customer;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The one place a sale's money is computed
 * (F8.1). The preview endpoint and, from
 * F8.3, the invoice create/post actions all
 * call `compute()` — the posted values are
 * the recomputation at posting time, never
 * a client-supplied price, discount, tax
 * amount, or total (E8.1).
 *
 * Price list resolution: the customer's own
 * list → the customer's group list → the
 * first active list. Per line: the unit
 * price comes from the resolved list for
 * that unit, with the best quantity break
 * (highest min_quantity at or below the
 * line quantity) — unless the line carries
 * an explicit `unit_price_override` from a
 * user with `sales.edit_price`, which
 * replaces the list price (the floor and
 * the below-cost checks still run on the
 * effective price). The line discount is a
 * percent, or a fixed amount
 * (`discount_type` = `amount`, clamped to
 * the gross, with the percent derived); the
 * invoice discount is a percent of the
 * discounted gross or an amount, allocated
 * pro-rata by the discounted gross
 * (Section 2: the net before tax for
 * exclusive lines, the gross total for
 * inclusive lines — the same number, the
 * discounted gross), largest-line
 * remainder. Tax comes from the F3.9 seam
 * per line. The invoice total is the sum
 * of the rounded line totals exactly, and
 * net + tax == total, so the F8.12 journal
 * always balances. The credit position is
 * computed on the unpaid part of the
 * invoice (`$payingNow`): what is paid in
 * the same operation is not credit.
 */
final class SalesPricingService
{
    public function __construct(
        private readonly TaxLineCalculator $tax,
        private readonly UnitConversionService $units,
        private readonly LastSalePriceService $lastSalePrice,
        private readonly PriceApprovalService $priceApprovals,
        private readonly CreditControlService $credit,
        private readonly PermissionService $permissions,
    ) {}

    /**
     * @param  list<array{product_id: int, variant_id: int|null, unit_id: int, unit_quantity: string, discount_percent: string|null, discount_type?: string, discount_amount?: string|null, adjustment_direction?: string|null, unit_price_override?: string|null, is_tax_inclusive: bool|null, use_last_price?: bool, cable_roll_id?: int|null}>  $lines
     * @param  User|null  $actor  The actor, for the per-role discount limit (null skips it).
     * @param  int|null  $warehouseId  The warehouse, for the below-cost check (null skips it).
     * @param  string|null  $paymentType  cash | credit | partial — the credit position is computed on the unpaid part (cash pays in full, partial pays $paidAmount, credit pays nothing). Null counts the whole total, as before.
     * @param  string|null  $paidAmount  The amount paid in the same operation, in base currency (only read for a partial payment).
     * @return array{price_list: array{id: int, name: string}, lines: list<array{product_id: int, variant_id: int|null, unit_id: int, unit_quantity: string, unit_price: string, unit_price_override: string|null, gross: string, discount_percent: string, discount_type: string, adjustment_direction: string, line_discount: string, allocated_invoice_discount: string, net: string, tax: string, tax_class: string, rate: string, line_total: string, is_tax_inclusive: bool}>, gross_total: string, line_discount_total: string, invoice_discount_total: string, net_total: string, tax_total: string, total: string, warnings: list<array<string, mixed>>, violations: list<array<string, mixed>>}
     */
    public function compute(
        Business $business,
        ?Customer $customer,
        array $lines,
        ?string $invoiceDiscountPercent,
        ?string $invoiceDiscountAmount,
        ?bool $isTaxInclusive,
        ?CarbonImmutable $date = null,
        ?User $actor = null,
        ?int $warehouseId = null,
        ?string $paymentType = null,
        ?string $paidAmount = null,
        ?string $invoiceAdjustmentDirection = null,
    ): array {
        $priceList = $this->resolvePriceList($business, $customer);
        $date ??= CarbonImmutable::now();
        $invoiceInclusive = $isTaxInclusive ?? (bool) ($business->settings->tax_inclusive ?? false);

        $discountedGrosses = [];
        $prepared = [];

        foreach ($lines as $line) {
            $product = Product::query()
                ->where('business_id', $business->getKey())
                ->find((int) $line['product_id']);

            if ($product === null) {
                throw ValidationException::withMessages([
                    'lines' => trans('sales.product_not_found'),
                ]);
            }

            try {
                $snapshot = $this->units->snapshot($product, (int) $line['unit_id'], (string) $line['unit_quantity']);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['lines' => $e->getMessage()]);
            }

            $variantId = ($line['variant_id'] ?? null) !== null ? (int) $line['variant_id'] : null;

            // The resolved price row carries the
            // floor (F3.3) even when the price
            // itself comes from the customer's
            // history (F8.4) — an applied last
            // price never bypasses the floor.
            $priceRow = $this->priceRowFor(
                $business,
                $priceList,
                $product,
                $variantId,
                (int) $line['unit_id'],
                (string) $line['unit_quantity'],
            );

            // An explicit unit price (F8.2): a
            // user with `sales.edit_price` may
            // price a line off the list. The
            // override replaces the resolved
            // price — the floor (from the price
            // row, still fetched above) and the
            // below-cost checks still run on
            // the effective price, so an
            // override can never smuggle a line
            // past them. Without the permission
            // the line is refused, never priced.
            $override = ($line['unit_price_override'] ?? null) !== null && (string) $line['unit_price_override'] !== ''
                ? BigDecimal::of((string) $line['unit_price_override'])
                : null;

            if ($override !== null
                && ($actor === null || ! $this->permissions->userCan($actor, $business, 'sales.edit_price'))
            ) {
                throw ValidationException::withMessages([
                    'lines' => trans('sales.price_edit_refused'),
                ]);
            }

            // One-click apply (F8.4): the price is
            // still resolved server-side — the
            // client sends a boolean choice, the
            // engine looks the customer's last
            // posted price up itself. No history
            // (or no customer, or the walk-in)
            // refuses instead of inventing one.
            // An explicit override wins over the
            // last price.
            if ($override !== null) {
                $unitPrice = $override;
            } elseif (($line['use_last_price'] ?? false) === true) {
                $unitPrice = $customer !== null
                    ? $this->lastSalePrice->lastPrice($business, $customer, $product->getKey(), $variantId, (int) $line['unit_id'])
                    : null;

                if ($unitPrice === null) {
                    throw ValidationException::withMessages([
                        'lines' => trans('sales.no_last_price'),
                    ]);
                }
            } else {
                $unitPrice = BigDecimal::of($priceRow->price);
            }

            $gross = BigDecimal::of($line['unit_quantity'])
                ->multipliedBy($unitPrice)
                ->toScale(4, RoundingMode::HalfUp);

            // The line discount is a percent —
            // or a fixed amount (`discount_type`
            // = `amount`): the amount is clamped
            // to the gross (a discount can never
            // exceed the line), and the percent
            // is derived from it so the stored
            // line keeps one meaning for
            // `discount_percent` either way.
            $discountType = ($line['discount_type'] ?? 'percent') === 'amount' ? 'amount' : 'percent';

            // Adjustment direction: a discount
            // (default) or an addition (زيادة)
            // that increases the net before tax,
            // mirroring the discount. The signed
            // line discount is negative for an
            // addition, so every downstream total
            // (tax, allocation, posting) follows
            // from the sign alone.
            $adjustmentDirection = ($line['adjustment_direction'] ?? 'discount') === 'addition'
                ? 'addition'
                : 'discount';

            if ($discountType === 'amount') {
                $lineDiscount = BigDecimal::of((string) ($line['discount_amount'] ?? '0'))->abs();

                if ($adjustmentDirection === 'discount' && $lineDiscount->isGreaterThan($gross)) {
                    $lineDiscount = $gross;
                }

                $discountPercent = $gross->isZero()
                    ? BigDecimal::zero()
                    : $lineDiscount->dividedBy($gross, 4, RoundingMode::HalfUp)->multipliedBy('100');
            } else {
                $discountPercent = ($line['discount_percent'] ?? null) !== null
                    ? BigDecimal::of($line['discount_percent'])->abs()
                    : BigDecimal::zero();

                if ($adjustmentDirection === 'discount' && $discountPercent->isGreaterThan('100')) {
                    throw ValidationException::withMessages([
                        'lines' => trans('sales.discount_percent_range'),
                    ]);
                }

                $lineDiscount = $gross
                    ->multipliedBy($discountPercent)
                    ->dividedBy('100', 4, RoundingMode::HalfUp);
            }

            if ($adjustmentDirection === 'addition') {
                $lineDiscount = $lineDiscount->negated();
            }

            $discounted = $gross->minus($lineDiscount);

            $discountedGrosses[] = $discounted;
            $prepared[] = [
                'product' => $product,
                'product_id' => (int) $line['product_id'],
                'variant_id' => ($line['variant_id'] ?? null) !== null ? (int) $line['variant_id'] : null,
                'unit_id' => (int) $line['unit_id'],
                'unit_quantity' => (string) $line['unit_quantity'],
                'base_quantity' => $snapshot->baseQuantity->toStorageString(),
                'floor' => $priceRow->minimum_price,
                'cable_roll_id' => ($line['cable_roll_id'] ?? null) !== null ? (int) $line['cable_roll_id'] : null,
                'unit_price' => (string) $unitPrice->toScale(4, RoundingMode::HalfUp),
                'unit_price_override' => $override !== null ? (string) $override->toScale(4, RoundingMode::HalfUp) : null,
                'gross' => (string) $gross,
                'discount_percent' => (string) $discountPercent->toScale(4, RoundingMode::HalfUp),
                'discount_type' => $discountType,
                'adjustment_direction' => $adjustmentDirection,
                'line_discount' => (string) $lineDiscount,
                'discounted_gross' => $discounted,
                'is_tax_inclusive' => $line['is_tax_inclusive'] ?? $invoiceInclusive,
            ];
        }

        $discountedTotal = $this->sum($discountedGrosses);

        $invoiceDiscount = $invoiceDiscountPercent !== null
            ? $discountedTotal
                ->multipliedBy(BigDecimal::of($invoiceDiscountPercent))
                ->dividedBy('100', 4, RoundingMode::HalfUp)
            : BigDecimal::of($invoiceDiscountAmount ?? '0');

        // Invoice-level direction mirrors the
        // line one: an addition increases the
        // taxable net (signed negative), a
        // discount may never exceed the
        // discounted gross.
        $invoiceDirection = $invoiceAdjustmentDirection === 'addition' ? 'addition' : 'discount';
        $invoiceDiscount = $invoiceDiscount->abs();

        if ($invoiceDirection === 'discount' && $invoiceDiscount->isGreaterThan($discountedTotal)) {
            throw ValidationException::withMessages([
                'invoice_discount' => trans('sales.discount_exceeds_subtotal'),
            ]);
        }

        if ($invoiceDirection === 'addition') {
            $invoiceDiscount = $invoiceDiscount->negated();
        }

        $shares = $this->allocate((string) $invoiceDiscount, $discountedGrosses);

        $computed = [];
        $warnings = [];
        $violations = [];
        $grossTotal = BigDecimal::zero();
        $lineDiscountTotal = BigDecimal::zero();
        $netTotal = BigDecimal::zero();
        $taxTotal = BigDecimal::zero();
        $total = BigDecimal::zero();

        foreach ($prepared as $index => $line) {
            $taxable = $line['discounted_gross']->minus($shares[$index]);

            $breakdown = $this->tax->forLine(
                $business,
                $line['product'],
                (string) $taxable->toScale(2, RoundingMode::HalfUp),
                (bool) $line['is_tax_inclusive'],
                $date,
            );

            $net = BigDecimal::of($breakdown['net']);
            $tax = BigDecimal::of($breakdown['tax']);
            $lineTotal = $net->plus($tax);

            $computed[] = [
                'product_id' => $line['product_id'],
                'variant_id' => $line['variant_id'],
                'unit_id' => $line['unit_id'],
                'unit_quantity' => $line['unit_quantity'],
                'unit_price' => $line['unit_price'],
                'unit_price_override' => $line['unit_price_override'],
                'gross' => $line['gross'],
                'discount_percent' => $line['discount_percent'],
                'discount_type' => $line['discount_type'],
                'adjustment_direction' => $line['adjustment_direction'],
                'line_discount' => $line['line_discount'],
                'allocated_invoice_discount' => (string) $shares[$index]->toScale(4, RoundingMode::HalfUp),
                'net' => (string) $net->toScale(4, RoundingMode::HalfUp),
                'tax' => (string) $tax->toScale(4, RoundingMode::HalfUp),
                'tax_class' => (string) $breakdown['tax_class'],
                'rate' => (string) $breakdown['rate'],
                'line_total' => (string) $lineTotal->toScale(4, RoundingMode::HalfUp),
                'is_tax_inclusive' => (bool) $line['is_tax_inclusive'],
            ];

            // F8.5: the floor, the below-cost
            // policy and the discount limit are
            // checked on the EFFECTIVE price (the
            // net after the line discount and the
            // allocated invoice discount) — a
            // discount can never smuggle a line
            // past them.
            [$lineWarnings, $lineViolations] = $this->checkLine($business, $actor, $warehouseId, $line, $net, $index);
            $warnings = array_merge($warnings, $lineWarnings);
            $violations = array_merge($violations, $lineViolations);

            $grossTotal = $grossTotal->plus(BigDecimal::of($line['gross']));
            $lineDiscountTotal = $lineDiscountTotal->plus(BigDecimal::of($line['line_discount']));
            $netTotal = $netTotal->plus($net);
            $taxTotal = $taxTotal->plus($tax);
            $total = $total->plus($lineTotal);
        }

        // The credit position is computed on
        // the UNPAID part of the invoice —
        // what is paid in the same operation
        // is not credit (a cash sale to a
        // zero-limit customer is not over the
        // limit). Without a payment type the
        // whole total counts, as before.
        $totalScaled = (string) $total->toScale(4, RoundingMode::HalfUp);
        $unpaid = $paymentType === null
            ? null
            : match ($paymentType) {
                'cash' => '0.0000',
                'partial' => (string) BigDecimal::of($totalScaled)
                    ->minus(BigDecimal::of($paidAmount ?? '0'))
                    ->toScale(4, RoundingMode::HalfUp),
                default => $totalScaled,
            };

        return [
            'price_list' => [
                'id' => (int) $priceList->getKey(),
                'name' => (string) $priceList->name,
            ],
            'lines' => $computed,
            'gross_total' => (string) $grossTotal->toScale(4, RoundingMode::HalfUp),
            'line_discount_total' => (string) $lineDiscountTotal->toScale(4, RoundingMode::HalfUp),
            'invoice_discount_total' => (string) $invoiceDiscount->toScale(4, RoundingMode::HalfUp),
            'net_total' => (string) $netTotal->toScale(4, RoundingMode::HalfUp),
            'tax_total' => (string) $taxTotal->toScale(4, RoundingMode::HalfUp),
            'total' => (string) $total->toScale(4, RoundingMode::HalfUp),
            'warnings' => $warnings,
            'violations' => $violations,
            'credit' => $customer !== null
                ? $this->credit->creditPosition($business, $customer, (string) $total->toScale(4, RoundingMode::HalfUp), CarbonImmutable::today(), $unpaid)
                : null,
        ];
    }

    /**
     * Normalise the invoice discount inputs:
     * the `invoice_discount_type` +
     * `invoice_discount_value` pair wins;
     * otherwise the legacy percent / amount
     * fields. Returns [percent|null,
     * amount|null] for `compute()`.
     *
     * @return array{0: string|null, 1: string|null}
     */
    public static function invoiceDiscountParts(
        ?string $type,
        ?string $value,
        ?string $legacyPercent,
        ?string $legacyAmount,
    ): array {
        if ($type === 'percent') {
            return [$value, null];
        }

        if ($type === 'amount') {
            return [null, $value];
        }

        return [$legacyPercent, $legacyAmount];
    }

    /**
     * The base-unit price for the lookup
     * endpoints: the base unit (id + name)
     * and its price in the applicable list
     * (no customer → the first active list).
     * Never throws: a lookup that cannot
     * price a product still lists it, with
     * nulls. The price is the best quantity
     * break at quantity 1.
     *
     * @return array{unit_id: int|null, unit_name: string|null, unit_price: string|null}
     */
    public function baseUnitPrice(Business $business, Product $product): array
    {
        $baseUnit = $product->productUnits()
            ->where('unit_role', ProductUnit::ROLE_BASE)
            ->with('unit:id,name_ar')
            ->first();

        if ($baseUnit === null) {
            return ['unit_id' => null, 'unit_name' => null, 'unit_price' => null];
        }

        try {
            $priceList = $this->resolvePriceList($business, null);
        } catch (ValidationException) {
            return [
                'unit_id' => (int) $baseUnit->unit_id,
                'unit_name' => $baseUnit->unit !== null ? $baseUnit->unit->name_ar : null,
                'unit_price' => null,
            ];
        }

        $row = ProductPrice::query()
            ->where('business_id', $business->getKey())
            ->where('price_list_id', $priceList->getKey())
            ->where('product_id', $product->getKey())
            ->where('variant_id', null)
            ->where('unit_id', (int) $baseUnit->unit_id)
            ->where('min_quantity', '<=', 1)
            ->orderByDesc('min_quantity')
            ->first();

        return [
            'unit_id' => (int) $baseUnit->unit_id,
            'unit_name' => $baseUnit->unit !== null ? $baseUnit->unit->name_ar : null,
            'unit_price' => $row !== null ? (string) $row->price : null,
        ];
    }

    /**
     * Price protection for one prepared line
     * (F8.5). Returns [warnings, violations]:
     * a warning never blocks, a violation
     * needs an inline manager approval in
     * the calling action. The floor is a
     * hard block and throws here.
     *
     * @param  array<string, mixed>  $line
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function checkLine(
        Business $business,
        ?User $actor,
        ?int $warehouseId,
        array $line,
        BigDecimal $net,
        int $index,
    ): array {
        $warnings = [];
        $violations = [];
        $gross = BigDecimal::of((string) $line['gross']);
        $quantity = BigDecimal::of((string) $line['unit_quantity']);
        $name = (string) $line['product']->name_ar;

        // 1. The floor (F3.3): the effective
        // unit price must not fall below the
        // resolved price row's minimum_price.
        if ($line['floor'] !== null) {
            $effectiveUnit = $quantity->isZero()
                ? BigDecimal::zero()
                : $net->dividedBy($quantity, 4, RoundingMode::HalfUp);

            if ($effectiveUnit->isLessThan(BigDecimal::of((string) $line['floor']))) {
                throw ValidationException::withMessages([
                    'lines' => trans('sales.below_price_floor', ['product' => $name]),
                ]);
            }
        }

        // 2. Below cost: the effective price
        // per BASE unit against the current
        // average cost (the warehouse balance,
        // or the roll's cost per meter for a
        // cable line).
        if ($warehouseId !== null) {
            $cost = $this->costBasis($business, $warehouseId, $line);
            $baseQuantity = BigDecimal::of((string) $line['base_quantity']);
            $effectiveBase = $baseQuantity->isZero()
                ? BigDecimal::zero()
                : $net->dividedBy($baseQuantity, 4, RoundingMode::HalfUp);

            if ($effectiveBase->isLessThan($cost)) {
                $entry = [
                    'type' => 'below_cost',
                    'line_index' => $index,
                    'product_name' => $name,
                    'effective_price' => (string) $effectiveBase->toScale(4, RoundingMode::HalfUp),
                    'average_cost' => (string) $cost->toScale(4, RoundingMode::HalfUp),
                ];

                $policy = $business->settings->below_cost_policy ?? BusinessSettings::BELOW_COST_WARN;

                if ($policy === BusinessSettings::BELOW_COST_BLOCK) {
                    throw ValidationException::withMessages([
                        'lines' => trans('sales.below_cost', ['product' => $name]),
                    ]);
                }

                if ($policy === BusinessSettings::BELOW_COST_APPROVAL) {
                    $violations[] = $entry;
                } elseif ($policy === BusinessSettings::BELOW_COST_WARN) {
                    $warnings[] = $entry;
                }
                // allow: nothing.
            }
        }

        // 3. The discount limit: the TOTAL
        // effective discount on the line (the
        // line discount plus the allocated
        // invoice discount) against the
        // actor's role limit.
        if ($actor !== null && ! $gross->isZero()) {
            $limit = $this->priceApprovals->discountLimitFor($business, $actor);

            if ($limit !== null) {
                $effectiveDiscount = $gross->minus($net)
                    ->dividedBy($gross, 4, RoundingMode::HalfUp)
                    ->multipliedBy('100');

                if ($effectiveDiscount->isGreaterThan($limit)) {
                    $violations[] = [
                        'type' => 'discount_limit',
                        'line_index' => $index,
                        'product_name' => $name,
                        'discount_percent' => (string) $effectiveDiscount->toScale(4, RoundingMode::HalfUp),
                        'limit' => (string) $limit->toScale(4, RoundingMode::HalfUp),
                    ];
                }
            }
        }

        return [$warnings, $violations];
    }

    /**
     * The cost basis per base unit for a line (F8.5).
     *
     * @param  array<string, mixed>  $line
     */
    private function costBasis(Business $business, int $warehouseId, array $line): BigDecimal
    {
        if (($line['cable_roll_id'] ?? null) !== null) {
            /** @var CableRoll|null $roll */
            $roll = CableRoll::query()
                ->where('business_id', $business->getKey())
                ->find((int) $line['cable_roll_id']);

            return $roll !== null ? BigDecimal::of($roll->cost_per_meter) : BigDecimal::zero();
        }

        $balance = StockBalance::balanceFor(
            (int) $business->getKey(),
            $warehouseId,
            (int) $line['product_id'],
            ($line['variant_id'] ?? null) !== null ? (int) $line['variant_id'] : null,
        );

        return BigDecimal::of($balance->average_cost);
    }

    /**
     * Customer list → group list → first
     * active list. An archived list never
     * prices a sale; with no active list
     * at all the preview is refused.
     */
    public function resolvePriceList(Business $business, ?Customer $customer): PriceList
    {
        $candidates = [];

        if ($customer !== null) {
            if ($customer->default_price_list_id !== null) {
                $candidates[] = (int) $customer->default_price_list_id;
            }

            $group = $customer->group;

            if ($group !== null && $group->default_price_list_id !== null) {
                $candidates[] = (int) $group->default_price_list_id;
            }
        }

        foreach ($candidates as $listId) {
            $list = PriceList::query()
                ->where('business_id', $business->getKey())
                ->where('status', PriceList::STATUS_ACTIVE)
                ->find($listId);

            if ($list !== null) {
                return $list;
            }
        }

        $fallback = PriceList::query()
            ->where('business_id', $business->getKey())
            ->where('status', PriceList::STATUS_ACTIVE)
            ->orderBy('id')
            ->first();

        if ($fallback === null) {
            throw ValidationException::withMessages([
                'price_list' => trans('sales.no_price_list'),
            ]);
        }

        return $fallback;
    }

    /**
     * The unit price for a line: the row for
     * (product, variant, unit) in the resolved
     * list with the highest min_quantity at or
     * below the line quantity (the best break).
     * No row → the preview is refused.
     */
    /**
     * The price row in effect for a line:
     * the highest min_quantity at or below
     * the line quantity. The caller reads
     * both the price and the row's floor
     * (F8.5) from it.
     */
    private function priceRowFor(
        Business $business,
        PriceList $priceList,
        Product $product,
        ?int $variantId,
        int $unitId,
        string $unitQuantity,
    ): ProductPrice {
        $row = ProductPrice::query()
            ->where('business_id', $business->getKey())
            ->where('price_list_id', $priceList->getKey())
            ->where('product_id', $product->getKey())
            ->where('variant_id', $variantId)
            ->where('unit_id', $unitId)
            ->where('min_quantity', '<=', $unitQuantity)
            ->orderByDesc('min_quantity')
            ->first();

        if ($row === null) {
            throw ValidationException::withMessages([
                'lines' => trans('sales.no_price_for_line', [
                    'product' => $product->name_ar,
                    'code' => $product->sku,
                    'price_list' => $priceList->name,
                ]),
            ]);
        }

        return $row;
    }

    /**
     * Split $total pro-rata by $weights
     * (4dp half-up); the rounding remainder
     * goes to the largest weight, so the
     * shares sum to $total exactly (Section 2).
     *
     * @param  list<BigDecimal>  $weights
     * @return list<BigDecimal>
     */
    private function allocate(string $total, array $weights): array
    {
        $totalAmount = BigDecimal::of($total);
        $count = count($weights);

        if ($count === 0 || $totalAmount->isZero()) {
            return array_map(fn () => BigDecimal::zero(), $weights);
        }

        $weightSum = $this->sum($weights);

        if ($weightSum->isZero()) {
            return array_map(fn () => BigDecimal::zero(), $weights);
        }

        $shares = [];
        $largestIndex = 0;

        foreach ($weights as $index => $weight) {
            if ($weight->isGreaterThan($weights[$largestIndex])) {
                $largestIndex = $index;
            }

            $shares[] = $totalAmount
                ->multipliedBy($weight)
                ->dividedBy($weightSum, 4, RoundingMode::HalfUp);
        }

        $remainder = $totalAmount->minus($this->sum($shares));

        if (! $remainder->isZero()) {
            $shares[$largestIndex] = $shares[$largestIndex]->plus($remainder);
        }

        return $shares;
    }

    /** @param  list<BigDecimal>  $values */
    private function sum(array $values): BigDecimal
    {
        $sum = BigDecimal::zero();

        foreach ($values as $value) {
            $sum = $sum->plus($value);
        }

        return $sum;
    }
}
