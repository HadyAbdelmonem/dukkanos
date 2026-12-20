<?php

declare(strict_types=1);

namespace App\Modules\Bridge\Services;

use App\Modules\Bridge\Models\BridgeReceipt;
use App\Modules\Bridge\Support\BridgeTenant;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockAvailabilityService;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Actions\ConfirmSalesOrderAction;
use App\Modules\Sales\Actions\CreateSalesReturnAction;
use App\Modules\Sales\Actions\CreateSalesOrderAction;
use App\Modules\Sales\Actions\FulfillSalesOrderAction;
use App\Modules\Sales\Actions\PostSalesReturnAction;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Turns a website order into a real DukkanOS sale.
 *
 * The website's reference is the idempotency key: the same reference returns
 * the stored receipt and never sells a second unit. Everything else goes
 * through the existing Sales actions, in the order the app itself uses for a
 * counter sale that is tracked as an order: CreateSalesOrderAction (draft) ->
 * ConfirmSalesOrderAction (reserves the units) -> FulfillSalesOrderAction
 * (posts the invoice from the order and consumes the reservations). The sale
 * therefore posts exactly like a shop sale — the same stock movements, the
 * same journals, the same negative-stock guard — and the invoice hangs off
 * the sales order through sales_invoices.sales_order_id, which is the link
 * the app's own fulfillment writes.
 */
final class BridgeSaleService
{
    public function __construct(
        private readonly StockAvailabilityService $availability,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function sell(array $payload): array
    {
        $reference = trim((string) ($payload['reference'] ?? ''));
        $lines = $payload['lines'] ?? [];

        if ($reference === '' || ! is_array($lines) || $lines === []) {
            return ['ok' => false, 'error' => 'bad_request'];
        }

        $business = $this->business();
        if ($business === null) {
            return ['ok' => false, 'error' => 'no_business'];
        }

        // The idempotency guard belongs to this business only: another shop's
        // reference is never visible here, and never replayed back.
        $existing = BridgeReceipt::query()
            ->where('business_id', (int) $business->getKey())
            ->where('reference', $reference)
            ->first();
        if ($existing !== null) {
            return $this->receiptResponse($existing, true);
        }

        $warehouseId = $this->warehouseId($business);
        if ($warehouseId === 0) {
            return ['ok' => false, 'error' => 'no_warehouse'];
        }

        $resolved = [];
        foreach ($lines as $line) {
            $sku = trim((string) ($line['sku'] ?? ''));
            $quantity = (string) ($line['quantity'] ?? '0');

            if ($sku === '' || (float) $quantity <= 0) {
                return $this->refuse($business, $reference, 'bad_line', 'سطر غير صالح في الطلب');
            }

            $product = Product::query()
                ->where('business_id', (int) $business->getKey())
                ->whereRaw('UPPER(TRIM(sku)) = ?', [mb_strtoupper($sku)])
                ->first();

            if ($product === null) {
                return $this->refuse($business, $reference, 'unknown_sku', 'الكود مش موجود في دفتر المحل: '.$sku, ['sku' => $sku]);
            }

            $available = $this->availability->availableFor($business, $warehouseId, (int) $product->getKey(), null);
            if ((float) $available < (float) $quantity) {
                return $this->refuse(
                    $business,
                    $reference,
                    'insufficient',
                    'الكمية المتاحة من '.$product->name_ar.' هي '.$available,
                    ['sku' => $sku, 'available' => $available, 'product' => (string) $product->name_ar],
                );
            }

            $resolved[] = [
                'product_id' => (int) $product->getKey(),
                'unit_quantity' => $quantity,
                'name' => (string) $product->name_ar,
                'sku' => $sku,
            ];
        }

        $actor = $this->actor($business);
        if ($actor === null) {
            return ['ok' => false, 'error' => 'no_actor'];
        }

        try {
            $invoice = DB::transaction(function () use ($business, $warehouseId, $resolved, $actor, $reference, $payload) {
                // The last-unit rule: lock every stock balance row this order
                // touches, in the app's own ascending order, and only then
                // decide. The shop's own sale locks the same rows first, so of
                // two simultaneous sales of the final unit exactly one gets
                // past this point — whatever the business's negative-stock
                // setting says.
                StockBalanceLocker::lockKeys($business, array_map(
                    fn (array $line) => [$warehouseId, $line['product_id'], null],
                    $resolved,
                ));

                foreach ($resolved as $line) {
                    $available = $this->availability->availableFor($business, $warehouseId, $line['product_id'], null);
                    if ((float) $available < (float) $line['unit_quantity']) {
                        throw ValidationException::withMessages([
                            'lines' => 'الكمية المتاحة من '.$line['name'].' هي '.$available,
                        ]);
                    }
                }

                $order = app(CreateSalesOrderAction::class)($business, [
                    'customer_id' => $this->storeCustomer($business)->id,
                    'warehouse_id' => $warehouseId,
                    'notes' => 'طلب من الموقع — '.$reference,
                    'lines' => array_map(fn (array $line) => [
                        'product_id' => $line['product_id'],
                        'unit_quantity' => $line['unit_quantity'],
                    ], $resolved),
                ], $actor);

                // Confirmation is what reserves the units (F6.8); the
                // reservation is not a movement, so the sale still deducts
                // once — at fulfillment, when the invoice posts.
                app(ConfirmSalesOrderAction::class)($business, $order, $actor);

                $order = $order->fresh('lines');

                return app(FulfillSalesOrderAction::class)($business, $order, [
                    'warehouse_id' => $warehouseId,
                    'idempotency_key' => $reference,
                    'lines' => $order->lines->map(fn ($line) => [
                        'sales_order_line_id' => (int) $line->getKey(),
                        'unit_quantity' => (string) $line->unit_quantity,
                    ])->all(),
                ], $actor);
            });
        } catch (ValidationException $e) {
            $message = (string) (collect($e->errors())->flatten()->first() ?: 'تم رفض الطلب');

            return $this->refuse($business, $reference, 'refused', $message, ['errors' => $e->errors()]);
        } catch (Throwable $e) {
            return $this->refuse($business, $reference, 'error', $e->getMessage());
        }

        $receipt = $this->storeReceipt($business, $reference, 'accepted', (int) $invoice->getKey(), null, [
            'invoice_id' => (int) $invoice->getKey(),
            'document_number' => (string) $invoice->document_number,
            'total' => (string) $invoice->total_amount,
            'sales_order_id' => $invoice->sales_order_id !== null ? (int) $invoice->sales_order_id : null,
            'sales_order_number' => $invoice->sales_order_id !== null
                ? \App\Modules\Sales\Models\SalesOrder::query()->whereKey((int) $invoice->sales_order_id)->value('document_number')
                : null,
        ]);

        return $this->receiptResponse($receipt, false);
    }

    /**
     * The website could not save its own order: give the units back.
     *
     * @return array<string, mixed>
     */
    public function release(string $reference): array
    {
        $business = $this->business();
        if ($business === null) {
            return ['ok' => false, 'error' => 'no_business'];
        }

        $receipt = BridgeReceipt::query()
            ->where('business_id', (int) $business->getKey())
            ->where('reference', $reference)
            ->first();
        if ($receipt === null) {
            return ['ok' => true, 'released' => false, 'reason' => 'no_receipt'];
        }

        if ($receipt->status === 'released') {
            return ['ok' => true, 'released' => false, 'reason' => 'already_released'];
        }

        $invoiceId = (int) ($receipt->invoice_id ?? 0);

        if ($invoiceId === 0) {
            $receipt->forceFill(['status' => 'released'])->save();

            return ['ok' => true, 'released' => true];
        }

        $invoice = SalesInvoice::query()
            ->where('business_id', (int) $business->getKey())
            ->find($invoiceId);

        if ($invoice === null) {
            return ['ok' => false, 'error' => 'no_invoice'];
        }

        // Dukkan refuses to cancel an invoice that came from fulfilling a sales
        // order: its own rule is a return. So the release posts a full sales
        // return against the invoice, restocking the same lines and quantities,
        // which is what puts the units back and reverses the sale in the books.
        if ($invoice->status !== SalesInvoice::STATUS_POSTED) {
            return ['ok' => true, 'released' => false, 'reason' => 'invoice_'.$invoice->status, 'invoice_id' => $invoiceId];
        }

        $actor = $this->actor($business);
        if ($actor === null) {
            return ['ok' => false, 'error' => 'no_actor'];
        }

        try {
            $salesReturn = DB::transaction(function () use ($business, $invoice, $actor, $reference) {
                $invoice->loadMissing('lines');

                $created = app(CreateSalesReturnAction::class)($business, $invoice, [
                    'customer_id' => (int) $invoice->customer_id,
                    'warehouse_id' => (int) $invoice->warehouse_id,
                    'disposition' => 'restock',
                    'reason' => 'إلغاء طلب الموقع — '.$reference,
                    'lines' => $invoice->lines->map(fn ($line) => [
                        'sales_invoice_line_id' => (int) $line->getKey(),
                        'product_id' => (int) $line->product_id,
                        'unit_quantity' => (string) $line->unit_quantity,
                    ])->all(),
                ], $actor);

                // 'credit', not 'offset': the app refuses to offset a return
                // against the very invoice it was created from, and a website
                // order's customer is the shared store account, so the value
                // lands there as credit rather than being refunded in cash.
                return app(PostSalesReturnAction::class)($business, $created, [
                    'settlement' => 'credit',
                    'notes' => 'Website order cancelled '.$reference,
                ], $actor);
            });
        } catch (ValidationException $e) {
            return ['ok' => false, 'error' => 'refused', 'message' => (string) (collect($e->errors())->flatten()->first() ?: 'تم رفض الإرجاع')];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'error', 'message' => $e->getMessage()];
        }

        $receipt->forceFill([
            'status' => 'released',
            'result' => array_merge((array) ($receipt->result ?? []), [
                'sales_return_id' => (int) $salesReturn->getKey(),
                'sales_return_number' => (string) $salesReturn->document_number,
            ]),
        ])->save();

        return [
            'ok' => true,
            'released' => true,
            'invoice_id' => $invoiceId,
            'sales_return' => (string) $salesReturn->document_number,
        ];
    }

    /**
     * The business this request belongs to: decided by the key in
     * VerifyBridgeKey, never by anything the caller puts in the payload.
     */
    private function business(): ?Business
    {
        return BridgeTenant::business();
    }

    private function warehouseId(Business $business): int
    {
        $configured = config('bridge.warehouse_id');
        if ($configured !== null && $configured !== '') {
            // Only trust the configured warehouse when it is this business's.
            $owns = Warehouse::query()
                ->where('business_id', (int) $business->getKey())
                ->whereKey((int) $configured)
                ->exists();
            if ($owns) {
                return (int) $configured;
            }
        }

        $warehouse = Warehouse::query()->where('business_id', (int) $business->getKey())->orderBy('id')->first();

        return $warehouse !== null ? (int) $warehouse->getKey() : 0;
    }

    private function actor(Business $business): ?User
    {
        $member = BusinessMember::query()->where('business_id', (int) $business->getKey())->orderBy('id')->first();
        if ($member !== null) {
            $user = User::query()->find((int) $member->user_id);
            if ($user !== null) {
                return $user;
            }
        }

        return User::query()->orderBy('id')->first();
    }

    private function storeCustomer(Business $business): Customer
    {
        $customer = Customer::query()
            ->where('business_id', (int) $business->getKey())
            ->where('code', 'WEB-STORE')
            ->first();

        if ($customer !== null) {
            return $customer;
        }

        return Customer::query()->create([
            'business_id' => (int) $business->getKey(),
            'code' => 'WEB-STORE',
            'name' => 'طلبات الموقع',
            'status' => 'active',
            'is_walk_in' => false,
        ]);
    }

    /** @param  array<string, mixed>  $result */
    private function storeReceipt(Business $business, string $reference, string $status, ?int $invoiceId, ?string $reason, array $result): BridgeReceipt
    {
        try {
            return BridgeReceipt::query()->create([
                'business_id' => (int) $business->getKey(),
                'reference' => $reference,
                'status' => $status,
                'invoice_id' => $invoiceId,
                'reason' => $reason,
                'result' => $result,
            ]);
        } catch (QueryException) {
            return BridgeReceipt::query()->where('reference', $reference)->firstOrFail();
        }
    }

    /** @return array<string, mixed> */
    private function refuse(Business $business, string $reference, string $code, string $message, array $extra = []): array
    {
        $this->storeReceipt($business, $reference, 'refused', null, $message, ['error' => $code] + $extra);

        return ['ok' => false, 'error' => $code, 'message' => $message] + $extra;
    }

    /** @return array<string, mixed> */
    private function receiptResponse(BridgeReceipt $receipt, bool $duplicate): array
    {
        $result = is_array($receipt->result) ? $receipt->result : [];

        return [
            'ok' => $receipt->status === 'accepted',
            'duplicate' => $duplicate,
            'status' => $receipt->status,
            'invoice_id' => $receipt->invoice_id,
            'reason' => $receipt->reason,
        ] + $result;
    }
}
