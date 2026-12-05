<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\Alert;
use App\Modules\Business\Models\AlertRecipient;
use App\Modules\Business\Models\AlertRule;
use App\Modules\Business\Models\AlertSubscription;
use App\Modules\Business\Models\BackupPoint;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashSession;
use App\Modules\Business\Models\Cheque;
use App\Modules\Business\Models\DayClose;
use App\Modules\Business\Models\EmployeeCustody;
use App\Modules\Business\Support\AlertRuleRegistry;
use App\Modules\Catalog\Models\Product;
use App\Modules\Installments\Models\InstallmentPlan;
use App\Modules\Installments\Models\InstallmentRow;
use App\Modules\Installments\Services\InstallmentStatusService;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\SupplierRma;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\CollectionAgingService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Evaluates every available, enabled alert rule for one
 * business (F10.5, E10.6). Idempotent: a second run creates
 * nothing new (dedup on the open alert) and resolves nothing
 * that still matches. Alerts whose condition cleared are
 * RESOLVED (never deleted, never re-fired while clear — a
 * re-broken condition creates a NEW alert row). The service
 * posts nothing, moves no money and touches no ledger; it
 * only inserts alert + recipient rows.
 *
 * A match is a plain array the evaluator hands to the
 * creator; each rule's evaluator returns its matches and
 * the shared loop does the dedup / recipients / resolve.
 *
 * @phpstan-type AlertMatch array{entity_type: string, entity_id: int, title_key: string, title_params: array<string, string>, url: string, meta: array<string, string>}
 */
final class AlertEvaluationService
{
    public function __construct(
        private CollectionAgingService $aging,
        private DayCloseService $dayCloses,
        private PermissionService $permissions,
    ) {}

    /** @return array{created: int, resolved: int, recipients: int} */
    public function evaluate(Business $business): array
    {
        $created = 0;
        $resolved = 0;
        $recipients = 0;

        $base = (int) $business->getKey();

        $rules = AlertRule::query()
            ->where('business_id', $base)
            ->where('enabled', true)
            ->get()
            ->keyBy('key');

        foreach (AlertRuleRegistry::definitions() as $definition) {
            if (! $definition['available']) {
                continue;
            }

            $rule = $rules->get($definition['key']);

            if ($rule === null) {
                continue;
            }

            $method = 'evaluate'.Str::studly($definition['key']);

            /** @var list<AlertMatch> $matches */
            $matches = $this->{$method}($business, $rule);

            $seen = [];

            foreach ($matches as $match) {
                $dedup = $definition['key'].':'.$match['entity_type'].':'.$match['entity_id'];
                $seen[] = $dedup;

                $alert = Alert::query()->firstOrCreate(
                    [
                        'business_id' => $base,
                        'dedup_key' => $dedup,
                        'status' => Alert::STATUS_OPEN,
                    ],
                    [
                        'alert_rule_id' => $rule->getKey(),
                        'rule_key' => $definition['key'],
                        'severity' => $definition['severity'],
                        'title_key' => $match['title_key'],
                        'title_params' => $match['title_params'],
                        'entity_type' => $match['entity_type'],
                        'entity_id' => $match['entity_id'],
                        'url' => $match['url'],
                        'meta' => $match['meta'],
                    ],
                );

                if (! $alert->wasRecentlyCreated) {
                    continue;
                }

                $created++;
                $recipients += $this->createRecipients($business, $alert, $definition['permission']);
            }

            $stale = Alert::query()
                ->where('business_id', $base)
                ->where('rule_key', $definition['key'])
                ->where('status', Alert::STATUS_OPEN)
                ->whereNotIn('dedup_key', $seen)
                ->get();

            foreach ($stale as $alert) {
                $alert->update([
                    'status' => Alert::STATUS_RESOLVED,
                    'resolved_at' => CarbonImmutable::now(),
                ]);
                $resolved++;
            }
        }

        return ['created' => $created, 'resolved' => $resolved, 'recipients' => $recipients];
    }

    private function createRecipients(Business $business, Alert $alert, string $permission): int
    {
        $base = (int) $business->getKey();
        $created = 0;

        $optedOut = AlertSubscription::query()
            ->where('business_id', $base)
            ->where('rule_key', $alert->rule_key)
            ->where('enabled', false)
            ->pluck('user_id')
            ->all();

        $members = BusinessMember::query()
            ->where('business_id', $base)
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->with('user')
            ->get();

        foreach ($members as $member) {
            $user = $member->user;

            if ($user === null) {
                continue;
            }

            if (in_array($user->getKey(), $optedOut, true)) {
                continue;
            }

            if (! $this->permissions->userCan($user, $business, $permission)) {
                continue;
            }

            $recipient = AlertRecipient::query()->firstOrCreate(
                ['alert_id' => $alert->getKey(), 'user_id' => $user->getKey()],
                ['read_at' => null],
            );

            if ($recipient->wasRecentlyCreated) {
                $created++;
            }
        }

        return $created;
    }

    private function today(Business $business): CarbonImmutable
    {
        $tz = $business->timezone ?: 'Africa/Cairo';

        return CarbonImmutable::now($tz);
    }

    /** @return list<AlertMatch> */
    private function evaluateLowStock(Business $business, AlertRule $rule): array
    {
        return $this->stockMatches($business, 'low_stock', static function (string $onHand, string $minimum): bool {
            return BigDecimal::of($onHand)->isGreaterThan(BigDecimal::zero())
                && BigDecimal::of($onHand)->isLessThan(BigDecimal::of($minimum));
        });
    }

    /** @return list<AlertMatch> */
    private function evaluateOutOfStock(Business $business, AlertRule $rule): array
    {
        return $this->stockMatches($business, 'out_of_stock', static function (string $onHand, string $minimum): bool {
            return BigDecimal::of($onHand)->isZero();
        });
    }

    /** @return list<AlertMatch> */
    private function evaluateNegativeStock(Business $business, AlertRule $rule): array
    {
        return $this->stockMatches($business, 'negative_stock', static function (string $onHand, string $minimum): bool {
            return BigDecimal::of($onHand)->isNegative();
        });
    }

    /**
     * The three stock rules share one query: on-hand summed
     * across the business's warehouses, per active product.
     * Only low_stock needs a minimum set (its threshold IS
     * the product's own minimum); out-of-stock and negative
     * stock fire for any active product, minimum or not.
     * The predicate keeps the three rules disjoint (low is
     * 0 < on-hand < minimum, out is exactly 0, negative is
     * below 0).
     *
     * @param  callable(string, string): bool  $matches
     * @return list<AlertMatch>
     */
    private function stockMatches(Business $business, string $key, callable $matches): array
    {
        $base = (int) $business->getKey();

        /** @var array<int, string> $onHand */
        $onHand = StockBalance::query()
            ->where('business_id', $base)
            ->selectRaw('product_id, SUM(on_hand) as on_hand')
            ->groupBy('product_id')
            ->pluck('on_hand', 'product_id')
            ->all();

        $query = Product::query()
            ->where('business_id', $base)
            ->where('status', Product::STATUS_ACTIVE)
            ->orderBy('id');

        if ($key === 'low_stock') {
            $query->whereNotNull('minimum_stock');
        }

        $products = $query->get();

        $out = [];

        foreach ($products as $product) {
            $hand = BigDecimal::of((string) ($onHand[(int) $product->getKey()] ?? '0'))
                ->toScale(3, RoundingMode::HalfUp)
                ->__toString();
            $minimum = BigDecimal::of((string) $product->minimum_stock)
                ->toScale(3, RoundingMode::HalfUp)
                ->__toString();

            if (! $matches($hand, $minimum)) {
                continue;
            }

            $out[] = [
                'entity_type' => 'product',
                'entity_id' => (int) $product->getKey(),
                'title_key' => 'alerts.titles.'.$key,
                'title_params' => [
                    'product' => (string) $product->name_ar,
                    'on_hand' => $hand,
                    'minimum' => $minimum,
                ],
                'url' => '/businesses/'.$base.'/products/'.(int) $product->getKey(),
                'meta' => ['on_hand' => $hand, 'minimum_stock' => $minimum],
            ];
        }

        return $out;
    }

    /** @return list<AlertMatch> */
    private function evaluateChequeDue(Business $business, AlertRule $rule): array
    {
        $base = (int) $business->getKey();
        $days = (int) ($rule->thresholds['days'] ?? 3);
        $limit = $this->today($business)->addDays($days)->toDateString();

        $cheques = Cheque::query()
            ->where('business_id', $base)
            ->where('direction', Cheque::DIRECTION_RECEIVED)
            ->whereIn('status', [Cheque::STATUS_IN_HAND, Cheque::STATUS_DEPOSITED])
            ->whereDate('due_date', '<=', $limit)
            ->orderBy('due_date')
            ->get();

        $out = [];

        foreach ($cheques as $cheque) {
            $out[] = [
                'entity_type' => 'cheque',
                'entity_id' => (int) $cheque->getKey(),
                'title_key' => 'alerts.titles.cheque_due',
                'title_params' => [
                    'number' => (string) $cheque->document_number,
                    'due_date' => (string) $cheque->due_date,
                    'amount' => BigDecimal::of((string) $cheque->amount)->toScale(4, RoundingMode::HalfUp)->__toString(),
                ],
                'url' => '/businesses/'.$base.'/cheques/'.(int) $cheque->getKey(),
                'meta' => [
                    'due_date' => (string) $cheque->due_date,
                    'amount' => BigDecimal::of((string) $cheque->amount)->toScale(4, RoundingMode::HalfUp)->__toString(),
                ],
            ];
        }

        return $out;
    }

    /** @return list<AlertMatch> */
    private function evaluateChequeBounced(Business $business, AlertRule $rule): array
    {
        $base = (int) $business->getKey();

        $cheques = Cheque::query()
            ->where('business_id', $base)
            ->where('direction', Cheque::DIRECTION_RECEIVED)
            ->where('status', Cheque::STATUS_BOUNCED)
            ->orderBy('due_date')
            ->get();

        $out = [];

        foreach ($cheques as $cheque) {
            $out[] = [
                'entity_type' => 'cheque',
                'entity_id' => (int) $cheque->getKey(),
                'title_key' => 'alerts.titles.cheque_bounced',
                'title_params' => [
                    'number' => (string) $cheque->document_number,
                    'amount' => BigDecimal::of((string) $cheque->amount)->toScale(4, RoundingMode::HalfUp)->__toString(),
                ],
                'url' => '/businesses/'.$base.'/cheques/'.(int) $cheque->getKey(),
                'meta' => [
                    'amount' => BigDecimal::of((string) $cheque->amount)->toScale(4, RoundingMode::HalfUp)->__toString(),
                ],
            ];
        }

        return $out;
    }

    /** @return list<AlertMatch> */
    private function evaluateCreditLimitExceeded(Business $business, AlertRule $rule): array
    {
        $base = (int) $business->getKey();

        $customers = Customer::query()
            ->where('business_id', $base)
            ->where('credit_limit', '>', '0')
            ->orderBy('id')
            ->get();

        $out = [];

        foreach ($customers as $customer) {
            // Outstanding is the sum of the customer's POSTED
            // invoices' outstanding amounts (the same measure
            // the aging service uses per invoice).
            $outstanding = SalesInvoice::query()
                ->where('business_id', $base)
                ->where('customer_id', $customer->getKey())
                ->where('status', SalesInvoice::STATUS_POSTED)
                ->get()
                ->reduce(
                    fn (BigDecimal $sum, SalesInvoice $invoice): BigDecimal => $sum->plus(BigDecimal::of($invoice->outstandingAmount())),
                    BigDecimal::zero(),
                )
                ->toScale(4, RoundingMode::HalfUp);
            $limit = BigDecimal::of((string) $customer->credit_limit)->toScale(4, RoundingMode::HalfUp);

            if ($outstanding->isLessThanOrEqualTo($limit)) {
                continue;
            }

            $out[] = [
                'entity_type' => 'customer',
                'entity_id' => (int) $customer->getKey(),
                'title_key' => 'alerts.titles.credit_limit_exceeded',
                'title_params' => [
                    'customer' => (string) $customer->name,
                    'outstanding' => $outstanding->__toString(),
                    'limit' => $limit->__toString(),
                ],
                'url' => '/businesses/'.$base.'/collections/'.(int) $customer->getKey(),
                'meta' => ['outstanding' => $outstanding->__toString(), 'limit' => $limit->__toString()],
            ];
        }

        return $out;
    }

    /** @return list<AlertMatch> */
    private function evaluateOverdueReceivables(Business $business, AlertRule $rule): array
    {
        $base = (int) $business->getKey();

        // One alert per overdue CUSTOMER (the collections
        // page is per customer; per-invoice alerts would spam
        // the center for a customer with 20 late invoices).
        $rows = $this->aging->overdueRows($business, $this->today($business));

        $out = [];

        foreach ($rows as $row) {
            $out[] = [
                'entity_type' => 'customer',
                'entity_id' => (int) $row['customer_id'],
                'title_key' => 'alerts.titles.overdue_receivables',
                'title_params' => [
                    'customer' => (string) $row['customer_name'],
                    'outstanding' => (string) $row['outstanding'],
                    'age_days' => (string) $row['max_age_days'],
                ],
                'url' => '/businesses/'.$base.'/collections/'.(int) $row['customer_id'],
                'meta' => [
                    'outstanding' => (string) $row['outstanding'],
                    'max_age_days' => (string) $row['max_age_days'],
                    'invoice_count' => (string) $row['invoice_count'],
                ],
            ];
        }

        return $out;
    }

    /**
     * Installment rows due within the threshold (F15.1, D8):
     * one alert per open row of an ACTIVE plan, due in
     * [today, today + days]. The outstanding is computed —
     * a paid row whose cached status is stale must not alert.
     *
     * @return list<AlertMatch>
     */
    private function evaluateInstallmentDue(Business $business, AlertRule $rule): array
    {
        $base = (int) $business->getKey();
        $today = $this->today($business)->toDateString();
        $days = (int) ($rule->thresholds['days'] ?? 3);
        $limit = $this->today($business)->addDays($days)->toDateString();

        return $this->installmentRowMatches($business, $today, $limit, 'installment_due');
    }

    /**
     * Installment rows past due (F15.1, D8): one alert per
     * open row of an ACTIVE plan, due before today, with a
     * positive outstanding. Critical — the money is late.
     *
     * @return list<AlertMatch>
     */
    private function evaluateInstallmentOverdue(Business $business, AlertRule $rule): array
    {
        $base = (int) $business->getKey();
        $today = $this->today($business)->toDateString();

        return $this->installmentRowMatches($business, null, $today, 'installment_overdue', true);
    }

    /**
     * Open rows of ACTIVE plans due in [$from, $to] — $from
     * null means no lower bound (overdue). A row matches only
     * when its computed outstanding is positive.
     *
     * @return list<AlertMatch>
     */
    private function installmentRowMatches(Business $business, ?string $from, string $to, string $titleKey, bool $exclusiveTo = false): array
    {
        $base = (int) $business->getKey();
        $statuses = app(InstallmentStatusService::class);

        $query = InstallmentRow::query()
            ->whereHas('plan', fn ($planQuery) => $planQuery
                ->where('business_id', $base)
                ->where('status', InstallmentPlan::STATUS_ACTIVE))
            ->whereIn('status', [
                InstallmentRow::STATUS_PENDING,
                InstallmentRow::STATUS_DUE,
                InstallmentRow::STATUS_OVERDUE,
                InstallmentRow::STATUS_PARTIAL,
            ])
            ->with(['plan.customer:id,name', 'plan.salesInvoice:id,document_number,currency'])
            ->orderBy('due_date');

        if ($from !== null) {
            $query->whereDate('due_date', '>=', $from);
        }

        $query->whereDate('due_date', $exclusiveTo ? '<' : '<=', $to);

        $out = [];

        foreach ($query->get() as $row) {
            $outstanding = $statuses->outstandingFor($row);

            if ($outstanding->isZero() || $outstanding->isNegative()) {
                continue;
            }

            $plan = $row->plan;
            $customer = $plan->customer;
            $invoice = $plan->salesInvoice;
            $out[] = [
                'entity_type' => 'installment_row',
                'entity_id' => (int) $row->getKey(),
                'title_key' => 'alerts.titles.'.$titleKey,
                'title_params' => [
                    'customer' => $customer === null ? '' : (string) $customer->name,
                    'number' => ($invoice === null ? '' : (string) $invoice->document_number).'-'.(string) $row->number,
                    'due_date' => $row->due_date->toDateString(),
                    'amount' => (string) $outstanding->toScale(4, RoundingMode::HalfUp),
                ],
                'url' => '/businesses/'.$base.'/installments/'.(int) $plan->getKey(),
                'meta' => [
                    'due_date' => $row->due_date->toDateString(),
                    'outstanding' => (string) $outstanding->toScale(4, RoundingMode::HalfUp),
                    'currency' => $invoice === null ? 'EGP' : (string) $invoice->currency,
                ],
            ];
        }

        return $out;
    }

    /** @return list<AlertMatch> */
    private function evaluateSupplierPaymentDue(Business $business, AlertRule $rule): array
    {
        $base = (int) $business->getKey();
        $days = (int) ($rule->thresholds['days'] ?? 7);
        $limit = $this->today($business)->addDays($days)->toDateString();

        $invoices = PurchaseInvoice::query()
            ->where('business_id', $base)
            ->where('status', PurchaseInvoice::STATUS_POSTED)
            ->orderBy('id')
            ->get();

        $suppliers = Supplier::query()
            ->where('business_id', $base)
            ->get()
            ->keyBy('id');

        $out = [];

        foreach ($invoices as $invoice) {
            $outstanding = BigDecimal::of($invoice->outstandingAmount())->toScale(4, RoundingMode::HalfUp);

            if ($outstanding->isLessThanOrEqualTo(BigDecimal::zero())) {
                continue;
            }

            // Due = posted_at + the SUPPLIER's payment terms
            // (ReportService::supplierAging, same convention);
            // a null posted_at means due today.
            $supplier = $suppliers->get((int) $invoice->supplier_id);
            $terms = $supplier === null ? 0 : (int) $supplier->payment_terms_days;
            $due = $invoice->posted_at === null
                ? $this->today($business)->toDateString()
                : CarbonImmutable::parse((string) $invoice->posted_at)->addDays($terms)->toDateString();

            if ($due > $limit) {
                continue;
            }

            $out[] = [
                'entity_type' => 'purchase_invoice',
                'entity_id' => (int) $invoice->getKey(),
                'title_key' => 'alerts.titles.supplier_payment_due',
                'title_params' => [
                    'number' => (string) $invoice->document_number,
                    'due_date' => $due,
                    'outstanding' => $outstanding->__toString(),
                ],
                'url' => '/businesses/'.$base.'/purchasing/invoices/'.(int) $invoice->getKey(),
                'meta' => ['due_date' => $due, 'outstanding' => $outstanding->__toString()],
            ];
        }

        return $out;
    }

    /** @return list<AlertMatch> */
    private function evaluateRmaOpenTooLong(Business $business, AlertRule $rule): array
    {
        $base = (int) $business->getKey();
        $days = (int) ($rule->thresholds['days'] ?? 14);
        $cutoff = $this->today($business)->startOfDay()->subDays($days);

        $rmas = SupplierRma::query()
            ->where('business_id', $base)
            ->whereIn('status', [SupplierRma::STATUS_LOGGED, SupplierRma::STATUS_SENT])
            ->orderBy('created_at')
            ->get();

        $out = [];

        foreach ($rmas as $rma) {
            // Age is measured from when the RMA went to the
            // supplier (sent_at), falling back to logged_at,
            // then created_at — an RMA that was only just
            // logged has not been "open too long" yet.
            $since = $rma->sent_at ?? $rma->logged_at ?? $rma->created_at;
            $age = (int) CarbonImmutable::parse((string) $since)->diffInDays($this->today($business));

            if ($age < $days) {
                continue;
            }

            $out[] = [
                'entity_type' => 'supplier_rma',
                'entity_id' => (int) $rma->getKey(),
                'title_key' => 'alerts.titles.rma_open_too_long',
                'title_params' => [
                    'number' => (string) $rma->document_number,
                    'age_days' => (string) $age,
                ],
                'url' => '/businesses/'.$base.'/purchasing/rmas/'.(int) $rma->getKey(),
                'meta' => ['age_days' => (string) $age, 'status' => (string) $rma->status],
            ];
        }

        return $out;
    }

    /** @return list<AlertMatch> */
    private function evaluateOldEmployeeCustody(Business $business, AlertRule $rule): array
    {
        $base = (int) $business->getKey();
        $days = (int) ($rule->thresholds['days'] ?? 30);
        $cutoff = $this->today($business)->startOfDay()->subDays($days);

        $custodies = EmployeeCustody::query()
            ->where('business_id', $base)
            ->where('status', EmployeeCustody::STATUS_OPEN)
            ->where('created_at', '<', $cutoff->setTimezone('UTC')->toDateTimeString())
            ->with('employee')
            ->orderBy('created_at')
            ->get();

        $out = [];

        foreach ($custodies as $custody) {
            $age = (int) CarbonImmutable::parse((string) $custody->created_at)->diffInDays($this->today($business));

            $out[] = [
                'entity_type' => 'employee_custody',
                'entity_id' => (int) $custody->getKey(),
                'title_key' => 'alerts.titles.old_employee_custody',
                'title_params' => [
                    'employee' => (string) $custody->employee->name,
                    'age_days' => (string) $age,
                    'amount' => BigDecimal::of((string) $custody->amount)->toScale(4, RoundingMode::HalfUp)->__toString(),
                ],
                'url' => '/businesses/'.$base.'/custody/'.(int) $custody->getKey(),
                'meta' => [
                    'age_days' => (string) $age,
                    'amount' => BigDecimal::of((string) $custody->amount)->toScale(4, RoundingMode::HalfUp)->__toString(),
                ],
            ];
        }

        return $out;
    }

    /** @return list<AlertMatch> */
    private function evaluateHighCountVariance(Business $business, AlertRule $rule): array
    {
        $base = (int) $business->getKey();
        $threshold = BigDecimal::of((string) ($rule->thresholds['amount'] ?? 100))->toScale(4, RoundingMode::HalfUp);

        $counts = StockCount::query()
            ->where('business_id', $base)
            ->where('status', StockCount::STATUS_APPLIED)
            ->with('lines')
            ->orderBy('id')
            ->get();

        $out = [];

        foreach ($counts as $count) {
            $value = BigDecimal::zero();

            foreach ($count->lines as $line) {
                $variance = BigDecimal::of((string) $line->variance);

                if ($variance->isZero()) {
                    continue;
                }

                $cost = StockBalance::balanceFor(
                    $base,
                    (int) $count->warehouse_id,
                    (int) $line->product_id,
                    $line->variant_id !== null ? (int) $line->variant_id : null,
                )->average_cost;

                $value = $value->plus(
                    $variance->abs()->multipliedBy(BigDecimal::of((string) $cost)),
                );
            }

            $value = $value->toScale(4, RoundingMode::HalfUp);

            if ($value->isLessThan($threshold)) {
                continue;
            }

            $out[] = [
                'entity_type' => 'stock_count',
                'entity_id' => (int) $count->getKey(),
                'title_key' => 'alerts.titles.high_count_variance',
                'title_params' => [
                    'number' => (string) $count->count_number,
                    'amount' => $value->__toString(),
                ],
                'url' => '/businesses/'.$base.'/inventory/counts/'.(int) $count->getKey(),
                'meta' => ['variance_value' => $value->__toString()],
            ];
        }

        return $out;
    }

    /** @return list<AlertMatch> */
    private function evaluateLargeDiscount(Business $business, AlertRule $rule): array
    {
        $base = (int) $business->getKey();
        $percent = BigDecimal::of((string) ($rule->thresholds['percent'] ?? 20))->toScale(4, RoundingMode::HalfUp);

        $invoices = SalesInvoice::query()
            ->where('business_id', $base)
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->whereHas('lines', fn ($query) => $query->where('discount_percent', '>=', $percent->__toString()))
            ->with(['lines' => fn ($query) => $query->orderByDesc('discount_percent')])
            ->orderBy('id')
            ->get();

        $out = [];

        foreach ($invoices as $invoice) {
            $worst = $invoice->lines->first();

            if ($worst === null) {
                continue;
            }

            $worstPercent = BigDecimal::of((string) $worst->discount_percent)->toScale(4, RoundingMode::HalfUp);

            $out[] = [
                'entity_type' => 'sales_invoice',
                'entity_id' => (int) $invoice->getKey(),
                'title_key' => 'alerts.titles.large_discount',
                'title_params' => [
                    'number' => (string) $invoice->document_number,
                    'percent' => $worstPercent->__toString(),
                ],
                'url' => '/businesses/'.$base.'/sales/invoices/'.(int) $invoice->getKey(),
                'meta' => ['discount_percent' => $worstPercent->__toString()],
            ];
        }

        return $out;
    }

    /** @return list<AlertMatch> */
    private function evaluateBelowCostSale(Business $business, AlertRule $rule): array
    {
        $base = (int) $business->getKey();

        $invoices = SalesInvoice::query()
            ->where('business_id', $base)
            ->where('status', SalesInvoice::STATUS_POSTED)
            ->with('lines')
            ->orderBy('id')
            ->get();

        $out = [];

        foreach ($invoices as $invoice) {
            $belowCost = false;

            foreach ($invoice->lines as $line) {
                // The same definition the profit service uses:
                // net revenue of the line vs its cost snapshot.
                $net = BigDecimal::of((string) $line->line_total)
                    ->minus(BigDecimal::of((string) $line->tax_amount));
                $cost = BigDecimal::of((string) $line->cost_snapshot)
                    ->multipliedBy(BigDecimal::of((string) $line->base_quantity));

                if ($net->isLessThan($cost)) {
                    $belowCost = true;
                    break;
                }
            }

            if (! $belowCost) {
                continue;
            }

            // No cost figure anywhere in the alert (D1 §1):
            // the title names the invoice only, and the
            // recipient permission is sales.view_profit.
            $out[] = [
                'entity_type' => 'sales_invoice',
                'entity_id' => (int) $invoice->getKey(),
                'title_key' => 'alerts.titles.below_cost_sale',
                'title_params' => ['number' => (string) $invoice->document_number],
                'url' => '/businesses/'.$base.'/sales/invoices/'.(int) $invoice->getKey(),
                'meta' => [],
            ];
        }

        return $out;
    }

    /** @return list<AlertMatch> */
    private function evaluateCashVariance(Business $business, AlertRule $rule): array
    {
        $base = (int) $business->getKey();
        $threshold = BigDecimal::of((string) ($rule->thresholds['amount'] ?? 50))->toScale(4, RoundingMode::HalfUp);

        $out = [];

        $sessions = CashSession::query()
            ->where('business_id', $base)
            ->where('status', CashSession::STATUS_LOCKED)
            ->whereNotNull('variance')
            ->where('variance', '!=', '0')
            ->orderBy('closed_at')
            ->get();

        foreach ($sessions as $session) {
            $variance = BigDecimal::of((string) $session->variance)->toScale(4, RoundingMode::HalfUp);

            if ($variance->abs()->isLessThan($threshold)) {
                continue;
            }

            $out[] = [
                'entity_type' => 'cash_session',
                'entity_id' => (int) $session->getKey(),
                'title_key' => 'alerts.titles.cash_variance',
                'title_params' => [
                    'number' => (string) $session->session_number,
                    'variance' => $variance->__toString(),
                ],
                'url' => '/businesses/'.$base.'/cash-accounts/'.(int) $session->cash_account_id.'/sessions/'.(int) $session->getKey(),
                'meta' => ['variance' => $variance->__toString()],
            ];
        }

        $closes = DayClose::query()
            ->where('business_id', $base)
            ->where('status', DayClose::STATUS_LOCKED)
            ->with('lines')
            ->orderBy('date')
            ->get();

        foreach ($closes as $close) {
            $total = BigDecimal::zero();

            foreach ($close->lines as $line) {
                if ($line->variance === null) {
                    continue;
                }

                $total = $total->plus(BigDecimal::of((string) $line->variance)->abs());
            }

            foreach ($this->dayCloses->recomputeDrift($close) as $row) {
                $total = $total->plus(BigDecimal::of((string) $row['drift'])->abs());
            }

            $total = $total->toScale(4, RoundingMode::HalfUp);

            if ($total->isLessThan($threshold)) {
                continue;
            }

            $out[] = [
                'entity_type' => 'day_close',
                'entity_id' => (int) $close->getKey(),
                'title_key' => 'alerts.titles.cash_variance',
                'title_params' => [
                    'number' => (string) $close->dateString(),
                    'variance' => $total->__toString(),
                ],
                'url' => '/businesses/'.$base.'/day-closes/'.(int) $close->getKey(),
                'meta' => ['variance' => $total->__toString()],
            ];
        }

        return $out;
    }

    /**
     * A missed or failed backup in the last 24 hours, or 3 consecutive
     * failures (F12.11, E12.10). One match per business: the dedup
     * key is the business itself, so the alert stays open until the
     * next successful point resolves it.
     *
     * @return list<AlertMatch>
     */
    private function evaluateBackupMissed(Business $business, AlertRule $rule): array
    {
        $base = (int) $business->getKey();

        if ($business->settings === null || ! (bool) $business->settings->backups_enabled) {
            return [];
        }

        $since = CarbonImmutable::now()->subHours(24);

        $bad = BackupPoint::query()
            ->where('business_id', $base)
            ->whereIn('status', [BackupPoint::STATUS_MISSED, BackupPoint::STATUS_FAILED])
            ->where('intended_at', '>=', $since->toDateTimeString())
            ->orderBy('intended_at', 'desc')
            ->first();

        $consecutive = BackupPoint::query()
            ->where('business_id', $base)
            ->orderBy('intended_at', 'desc')
            ->limit(3)
            ->get(['status'])
            ->filter(fn ($point): bool => in_array($point->status, [BackupPoint::STATUS_MISSED, BackupPoint::STATUS_FAILED], true))
            ->count();

        if ($bad === null && $consecutive < 3) {
            return [];
        }

        $latest = BackupPoint::query()
            ->where('business_id', $base)
            ->where('status', BackupPoint::STATUS_SUCCEEDED)
            ->orderBy('intended_at', 'desc')
            ->first();

        $gap = $latest === null
            ? '—'
            : (string) (int) abs(CarbonImmutable::now()->diffInMinutes($latest->intended_at));

        return [[
            'entity_type' => 'backup',
            'entity_id' => $base,
            'title_key' => 'alerts.titles.backup_missed',
            'title_params' => ['gap' => $gap],
            'url' => '/businesses/'.$base.'/backups',
            'meta' => ['gap_minutes' => $gap],
        ]];
    }
}
