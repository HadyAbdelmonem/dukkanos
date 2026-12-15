<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\CollectionPromise;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\CollectionAgingService;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Records a promise to pay (F9.6, E9.9). The promise snapshots
 * the customer's total outstanding at creation so kept/broken is
 * derived, never guessed. The promised amount must be above zero
 * and no more than the outstanding — a promise for money the
 * customer does not owe is meaningless — and the promised date
 * must be today or later (a promise about the past is already
 * broken, and broken is a verdict, not a starting state).
 *
 * @param array{
 *   customer_id: int,
 *   sales_invoice_id?: int|null,
 *   amount: string,
 *   promised_date: string,
 *   note?: string|null
 * } $data
 */
final class RecordCollectionPromiseAction extends Action
{
    public function __construct(
        private readonly CollectionAgingService $aging,
    ) {}

    protected function handle(mixed ...$args): CollectionPromise
    {
        /** @var Business $business */
        /** @var array{customer_id: int, sales_invoice_id?: int|null, amount: string, promised_date: string, note?: string|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();
        $today = CarbonImmutable::now()->toDateString();

        $customer = Customer::query()
            ->where('business_id', $businessId)
            ->where('id', (int) $data['customer_id'])
            ->first();

        if ($customer === null) {
            throw ValidationException::withMessages([
                'customer_id' => trans('collections.customer_not_found'),
            ]);
        }

        $invoice = null;

        if (($data['sales_invoice_id'] ?? null) !== null) {
            $invoice = SalesInvoice::query()
                ->where('business_id', $businessId)
                ->where('customer_id', $customer->getKey())
                ->where('id', (int) $data['sales_invoice_id'])
                ->first();

            if ($invoice === null) {
                throw ValidationException::withMessages([
                    'sales_invoice_id' => trans('collections.invoice_not_found'),
                ]);
            }
        }

        $amount = BigDecimal::of((string) $data['amount']);

        if ($amount->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'amount' => trans('collections.promise_amount_positive'),
            ]);
        }

        $outstanding = BigDecimal::of($this->aging->customerOutstanding($business, $customer));

        if ($amount->isGreaterThan($outstanding)) {
            throw ValidationException::withMessages([
                'amount' => trans('collections.promise_amount_exceeds_outstanding'),
            ]);
        }

        if ((string) $data['promised_date'] < $today) {
            throw ValidationException::withMessages([
                'promised_date' => trans('collections.promise_date_future'),
            ]);
        }

        $promise = CollectionPromise::query()->create([
            'business_id' => $businessId,
            'customer_id' => $customer->getKey(),
            'sales_invoice_id' => $invoice?->getKey(),
            'amount' => $amount->toScale(4)->__toString(),
            'outstanding_at_promise' => $outstanding->toScale(4)->__toString(),
            'promised_date' => $data['promised_date'],
            'note' => $data['note'] ?? null,
            'status' => CollectionPromise::STATUS_PROMISED,
            'created_by' => $actor->getKey(),
        ]);

        AuditLogger::record('collections.promise_created', $promise, [
            'customer_id' => $customer->getKey(),
            'amount' => $promise->amount,
            'promised_date' => $promise->promised_date->toDateString(),
        ], $actor, $businessId);

        return $promise;
    }
}
