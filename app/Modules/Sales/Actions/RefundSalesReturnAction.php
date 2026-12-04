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
use App\Modules\Sales\Models\SalesReturn;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Refunds a posted sales return in cash
 * (F8.9, settlement `refund`): a NEW
 * cash-out payment from the EXPLICIT
 * refund account — never a reversal of the
 * original receipt (that would refund the
 * whole payment, including the part the
 * customer still owes for). The journal is
 * Dr receivables / Cr method (the return
 * journal already debited `sales_returns`,
 * so the F5.6 engine's `refund` matrix row
 * — Dr `sales_returns` / Cr method — must
 * NOT be used here, it would debit the
 * returns account a second time).
 *
 * The refund is capped: Σ refunds for
 * returns of the linked invoice never
 * exceed what the customer paid on that
 * invoice. A partial refund is correct —
 * the unpaid part of the returned goods
 * simply cancels debt. A no-invoice
 * return cannot be refunded (there is no
 * paid amount to refund); a walk-in return
 * must be refunded (there is no credit
 * balance to leave it as).
 *
 * @param  array{cash_account_id: int, payment_method_id: int, notes?: string|null}  $data
 */
final class RefundSalesReturnAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesReturn $salesReturn */
        /** @var array{cash_account_id: int, payment_method_id: int, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $salesReturn, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $salesReturn->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'return' => trans('sales.return_foreign'),
            ]);
        }

        if (! $salesReturn->isPosted()) {
            throw ValidationException::withMessages([
                'status' => trans('sales.return_not_posted'),
            ]);
        }

        if (! $salesReturn->isLinked()) {
            throw ValidationException::withMessages([
                'settlement' => trans('sales.return_refund_unlinked_refused'),
            ]);
        }

        if ($salesReturn->refund_payment_id !== null) {
            throw ValidationException::withMessages([
                'settlement' => trans('sales.return_already_refunded'),
            ]);
        }

        $invoice = $salesReturn->invoice;

        if ($invoice === null) {
            throw ValidationException::withMessages([
                'invoice' => trans('sales.return_invoice_not_posted'),
            ]);
        }

        $account = CashAccount::query()
            ->where('business_id', $businessId)
            ->find((int) $data['cash_account_id']);

        if ($account === null) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('payments.cash_account_foreign'),
            ]);
        }

        $method = PaymentMethod::query()
            ->where('business_id', $businessId)
            ->find((int) $data['payment_method_id']);

        if ($method === null) {
            throw ValidationException::withMessages([
                'payment_method_id' => trans('payments.method_foreign'),
            ]);
        }

        // What the customer paid on the
        // linked invoice, minus what earlier
        // returns of that invoice already
        // refunded — the refund can never
        // exceed it.
        $paid = BigDecimal::of($invoice->allocatedAmount());

        $alreadyRefundedForInvoice = BigDecimal::of((string) Payment::query()
            ->join('sales_returns', 'sales_returns.id', '=', 'payments.sales_return_id')
            ->where('payments.business_id', $businessId)
            ->where('sales_returns.sales_invoice_id', $invoice->getKey())
            ->where('payments.payment_type', Payment::TYPE_PAYMENT)
            ->sum('payments.total_amount'));

        $refundable = $paid->minus($alreadyRefundedForInvoice);

        if ($refundable->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'settlement' => trans('sales.return_refund_nothing_paid'),
            ]);
        }

        $amount = BigDecimal::of($salesReturn->total_amount)->isLessThan($refundable)
            ? BigDecimal::of($salesReturn->total_amount)
            : $refundable;

        $methodKey = PaymentPostingService::methodKeyFor($account);

        return DB::transaction(function () use ($business, $businessId, $salesReturn, $invoice, $data, $actor, $amount, $method, $account, $methodKey): Payment {
            $refund = Payment::create([
                'business_id' => $businessId,
                'branch_id' => $salesReturn->branch_id,
                'document_number' => app(DocumentNumberService::class)->next(
                    $businessId, $salesReturn->branch_id, 'payment', 'PAY-', 4,
                ),
                'payment_type' => Payment::TYPE_PAYMENT,
                'party_type' => 'customer',
                'party_id' => (int) $salesReturn->customer_id,
                'total_amount' => (string) $amount->toScale(4, RoundingMode::HalfUp),
                'currency' => $invoice->currency,
                'exchange_rate' => '1.000000',
                'status' => Payment::STATUS_POSTED,
                'idempotency_key' => 'refund-return-'.$salesReturn->getKey(),
                'request_hash' => hash('sha256', 'refund-return:'.$salesReturn->getKey().':'.$amount->toScale(4)),
                'has_duplicate_reference' => false,
                'reverses_payment_id' => null,
                'refunds_payment_id' => null,
                'sales_return_id' => (int) $salesReturn->getKey(),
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
                    ['role' => 'receivables', 'side' => 'debit', 'amount' => (string) $amount->toScale(4, RoundingMode::HalfUp)],
                    ['role' => $methodKey, 'side' => 'credit', 'amount' => (string) $amount->toScale(4, RoundingMode::HalfUp)],
                ],
                $invoice->currency,
                '1.000000',
                CarbonImmutable::now(),
                'payment',
                (int) $refund->getKey(),
                $refund->document_number,
                $actor,
                $salesReturn->branch_id,
            );

            app(RecordCashMovementAction::class)(
                $business,
                $account,
                CashAccountMovement::DIRECTION_OUT,
                (string) $amount->toScale(4, RoundingMode::HalfUp),
                $invoice->currency,
                'customer_refund',
                'payment',
                (int) $refund->getKey(),
                $refund->document_number,
                [
                    'counterparty_id' => (int) $salesReturn->customer_id,
                    'counterparty_type' => 'customer',
                    'payment_method_id' => (int) $method->getKey(),
                    'external_reference' => null,
                ],
                $actor,
            );

            $salesReturn->update([
                'refund_payment_id' => (int) $refund->getKey(),
            ]);

            AuditLogger::record('sales.return_refunded', $salesReturn, [
                'document_number' => $salesReturn->document_number,
                'refund_number' => $refund->document_number,
                'amount' => (string) $amount->toScale(4, RoundingMode::HalfUp),
            ], $actor, $businessId);

            return $refund;
        });
    }
}
