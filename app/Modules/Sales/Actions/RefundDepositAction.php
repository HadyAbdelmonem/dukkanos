<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Actions\RecordCashMovementAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Payments\Services\PaymentPostingService;
use App\Modules\Sales\Models\SalesOrderDeposit;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Refunds the unapplied remainder of a sales
 * order deposit (F8.8, E8.12). This is a NEW
 * cash-out payment — never a reversal of the
 * deposit: `ReversePaymentAction` reverses
 * the WHOLE payment including any applied
 * part, so it cannot refund a partially
 * applied deposit. The journal is Dr
 * customer advances / Cr the explicit refund
 * account's method (matrix row
 * `advance_refund`); the plain customer
 * refund payment (Dr sales returns) is NOT
 * used — no sale happened. The original
 * deposit payment stays posted and linked
 * via `refunds_payment_id`, so the deposit
 * remains traceable.
 *
 * @param  array{cash_account_id: int, payment_method_id: int, amount?: string|null, notes?: string|null}  $data
 */
final class RefundDepositAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesOrderDeposit $deposit */
        /** @var array{cash_account_id: int, payment_method_id: int, amount?: string|null, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $deposit, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        $deposit->loadMissing(['order', 'payment']);

        if ((int) $deposit->order->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'deposit' => trans('sales.deposit_foreign'),
            ]);
        }

        $remainder = BigDecimal::of($deposit->remainderAmount());
        $unapplied = BigDecimal::of($deposit->payment->unappliedAmount());

        if (! $remainder->isPositive()) {
            throw ValidationException::withMessages([
                'deposit' => trans('sales.deposit_nothing_to_refund'),
            ]);
        }

        if ($remainder->compareTo($unapplied) > 0) {
            throw ValidationException::withMessages([
                'deposit' => trans('sales.deposit_remainder_mismatch'),
            ]);
        }

        $amount = ($data['amount'] ?? null) !== null
            ? BigDecimal::of((string) $data['amount'])
            : $remainder;

        if (! $amount->isPositive() || $amount->compareTo($remainder) > 0) {
            throw ValidationException::withMessages([
                'amount' => trans('sales.refund_amount_invalid'),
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

        $methodKey = PaymentPostingService::methodKeyFor($account);

        return DB::transaction(function () use ($business, $businessId, $deposit, $data, $actor, $amount, $method, $account, $methodKey): Payment {
            $order = $deposit->order;

            $refund = Payment::create([
                'business_id' => $businessId,
                'branch_id' => $order->branch_id,
                'document_number' => app(DocumentNumberService::class)->next(
                    $businessId, $order->branch_id, 'payment', 'PAY-', 4,
                ),
                'payment_type' => Payment::TYPE_PAYMENT,
                'party_type' => 'customer',
                'party_id' => (int) $order->customer_id,
                'total_amount' => (string) $amount->toScale(4, RoundingMode::HalfUp),
                'currency' => $order->currency,
                'exchange_rate' => '1.000000',
                'status' => Payment::STATUS_POSTED,
                'idempotency_key' => 'refund-deposit-'.$deposit->getKey(),
                'request_hash' => hash('sha256', 'refund-deposit:'.$deposit->getKey().':'.$amount->toScale(4)),
                'has_duplicate_reference' => false,
                'reverses_payment_id' => null,
                'refunds_payment_id' => (int) $deposit->payment_id,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->getKey(),
            ]);

            $refund->splits()->create([
                'payment_method_id' => (int) $method->getKey(),
                'cash_account_id' => (int) $account->getKey(),
                'amount' => (string) $amount->toScale(4, RoundingMode::HalfUp),
                'external_reference' => null,
                'verification_status' => 'staff_recorded',
            ]);

            app(MatrixPostingService::class)->postMultiLine(
                $business,
                [
                    ['role' => 'customer_advances', 'side' => 'debit', 'amount' => (string) $amount->toScale(4, RoundingMode::HalfUp)],
                    ['role' => $methodKey, 'side' => 'credit', 'amount' => (string) $amount->toScale(4, RoundingMode::HalfUp)],
                ],
                $order->currency,
                '1.000000',
                CarbonImmutable::now(),
                'payment',
                (int) $refund->getKey(),
                $refund->document_number,
                $actor,
                $order->branch_id,
            );

            app(RecordCashMovementAction::class)(
                $business,
                $account,
                CashAccountMovement::DIRECTION_OUT,
                (string) $amount->toScale(4, RoundingMode::HalfUp),
                $order->currency,
                'customer_refund',
                'payment',
                (int) $refund->getKey(),
                $refund->document_number,
                [
                    'counterparty_id' => (int) $order->customer_id,
                    'counterparty_type' => 'customer',
                    'payment_method_id' => (int) $method->getKey(),
                    'external_reference' => null,
                ],
                $actor,
            );

            $deposit->update([
                'refunded_amount' => (string) BigDecimal::of($deposit->refunded_amount)->plus($amount)->toScale(4, RoundingMode::HalfUp),
                'refund_payment_id' => (int) $refund->getKey(),
            ]);

            $deposit->update(['status' => $deposit->refresh()->deriveStatus()]);

            AuditLogger::record('sales.order_deposit_refunded', $order, [
                'document_number' => $order->document_number,
                'payment_number' => $deposit->payment->document_number,
                'refund_number' => $refund->document_number,
                'amount' => (string) $amount->toScale(4, RoundingMode::HalfUp),
            ], $actor, $businessId);

            return $refund;
        });
    }
}
