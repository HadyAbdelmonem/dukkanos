<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderDeposit;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Records a deposit (عربون) on a sales order
 * (F8.8). The deposit IS an F5.6 payment: a
 * receipt for the order's customer with NO
 * allocations, so the engine posts it as Dr
 * method account / Cr customer advances.
 * The payment is tied to the order by a
 * `sales_order_deposits` link row — the
 * payment itself is never edited. Several
 * deposits per order are allowed. The
 * order must still be open (draft, confirmed
 * or partially fulfilled); a fulfilled or
 * cancelled order takes no more money.
 *
 * @param  array{payment_method_id: int, cash_account_id: int, amount: string, notes?: string|null, idempotency_key?: string|null}  $data
 */
final class RecordOrderDepositAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesOrder $order */
        /** @var array{payment_method_id: int, cash_account_id: int, amount: string, notes?: string|null, idempotency_key?: string|null} $data */
        /** @var User $actor */
        [$business, $order, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $order->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'order' => trans('sales.order_foreign'),
            ]);
        }

        if ($order->isFulfilled() || $order->isCancelled()) {
            throw ValidationException::withMessages([
                'order' => trans('sales.order_deposit_refused'),
            ]);
        }

        $amount = BigDecimal::of($data['amount']);

        if (! $amount->isPositive()) {
            throw ValidationException::withMessages([
                'amount' => trans('sales.deposit_amount_positive'),
            ]);
        }

        $method = PaymentMethod::query()
            ->where('business_id', $businessId)
            ->find((int) $data['payment_method_id']);

        if ($method === null) {
            throw ValidationException::withMessages([
                'payment_method_id' => trans('sales.payment_method_foreign'),
            ]);
        }

        $account = CashAccount::query()
            ->where('business_id', $businessId)
            ->find((int) $data['cash_account_id']);

        if ($account === null) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('sales.cash_account_foreign'),
            ]);
        }

        $idempotencyKey = ($data['idempotency_key'] ?? null) !== null && $data['idempotency_key'] !== ''
            ? (string) $data['idempotency_key']
            : (string) Str::uuid();

        return DB::transaction(function () use ($business, $businessId, $order, $data, $actor, $amount, $idempotencyKey): SalesOrderDeposit {
            /** @var Payment $payment */
            $payment = app(RecordPaymentAction::class)($business, [
                'payment_type' => Payment::TYPE_RECEIPT,
                'party_type' => 'customer',
                'party_id' => (int) $order->customer_id,
                'branch_id' => $order->branch_id,
                'total_amount' => (string) $amount->toScale(4),
                'currency' => $order->currency,
                'notes' => $data['notes'] ?? null,
            ], [
                [
                    'payment_method_id' => (int) $data['payment_method_id'],
                    'cash_account_id' => (int) $data['cash_account_id'],
                    'amount' => (string) $amount->toScale(4),
                ],
            ], [], $idempotencyKey, $actor);

            // The payment action is idempotent
            // by key — a retried deposit must
            // not link the same payment twice.
            $deposit = SalesOrderDeposit::query()->firstOrCreate([
                'sales_order_id' => $order->getKey(),
                'payment_id' => $payment->getKey(),
            ], [
                'status' => SalesOrderDeposit::STATUS_ACTIVE,
            ]);

            AuditLogger::record('sales.order_deposit_recorded', $order, [
                'document_number' => $order->document_number,
                'payment_number' => $payment->document_number,
                'amount' => (string) $amount->toScale(4),
            ], $actor, $businessId);

            return $deposit;
        });
    }
}
