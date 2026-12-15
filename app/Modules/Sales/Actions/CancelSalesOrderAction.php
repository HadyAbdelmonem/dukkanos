<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\ReleaseStockReservationAction;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Sales\Models\SalesOrder;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a sales order (F8.8, E8.12). The
 * order must still be open (draft, confirmed
 * or partially fulfilled) — a fulfilled order
 * is done, and its invoices stand. What was
 * already applied to posted invoices has
 * settled and is untouched; only the
 * UNAPPLIED remainder of each deposit is
 * settled, by the business's deposit policy
 * (refund / forfeit / fee). Reservations are
 * released and the awaiting-arrival flags
 * clear. The cancellation itself needs the
 * `sales.cancel_order` permission (the
 * policy enforces it).
 *
 * @param  array{reason: string, refund_cash_account_id?: int|null, refund_payment_method_id?: int|null}  $data
 */
final class CancelSalesOrderAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesOrder $order */
        /** @var array{reason: string, refund_cash_account_id?: int|null, refund_payment_method_id?: int|null} $data */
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
                'order' => trans('sales.order_not_cancellable'),
            ]);
        }

        $settings = $business->settings;
        $policy = $settings !== null && $settings->deposit_policy !== ''
            ? $settings->deposit_policy
            : BusinessSettings::DEPOSIT_REFUND;
        $feePercent = $settings !== null
            ? BigDecimal::of($settings->deposit_fee_percent ?? '0.00')
            : BigDecimal::zero();

        if (! in_array($policy, BusinessSettings::DEPOSIT_POLICIES, true)) {
            $policy = BusinessSettings::DEPOSIT_REFUND;
        }

        $order->loadMissing('deposits.payment');

        $needsRefund = false;

        foreach ($order->deposits as $deposit) {
            if (BigDecimal::of($deposit->remainderAmount())->isPositive()) {
                if ($policy === BusinessSettings::DEPOSIT_REFUND) {
                    $needsRefund = true;
                } elseif ($policy === BusinessSettings::DEPOSIT_FEE) {
                    $fee = BigDecimal::of($deposit->remainderAmount())
                        ->multipliedBy($feePercent)
                        ->dividedBy('100', 4, RoundingMode::HalfUp);

                    if (BigDecimal::of($deposit->remainderAmount())->minus($fee)->isPositive()) {
                        $needsRefund = true;
                    }
                }
            }
        }

        if ($needsRefund && (($data['refund_cash_account_id'] ?? null) === null || ($data['refund_payment_method_id'] ?? null) === null)) {
            throw ValidationException::withMessages([
                'refund_cash_account_id' => trans('sales.refund_account_required'),
            ]);
        }

        return DB::transaction(function () use ($business, $businessId, $order, $data, $actor, $policy, $feePercent): SalesOrder {
            foreach ($order->deposits as $deposit) {
                $remainder = BigDecimal::of($deposit->remainderAmount());

                if (! $remainder->isPositive()) {
                    continue;
                }

                if ($policy === BusinessSettings::DEPOSIT_REFUND) {
                    app(RefundDepositAction::class)($business, $deposit, [
                        'cash_account_id' => (int) $data['refund_cash_account_id'],
                        'payment_method_id' => (int) $data['refund_payment_method_id'],
                        'amount' => (string) $remainder->toScale(4, RoundingMode::HalfUp),
                        'notes' => $data['reason'],
                    ], $actor);
                } elseif ($policy === BusinessSettings::DEPOSIT_FORFEIT) {
                    app(ForfeitDepositAction::class)($business, $deposit, [
                        'amount' => (string) $remainder->toScale(4, RoundingMode::HalfUp),
                    ], $actor);
                } else {
                    $fee = $remainder
                        ->multipliedBy($feePercent)
                        ->dividedBy('100', 4, RoundingMode::HalfUp);
                    $refundPart = $remainder->minus($fee);

                    if ($fee->isPositive()) {
                        app(ForfeitDepositAction::class)($business, $deposit, [
                            'amount' => (string) $fee->toScale(4, RoundingMode::HalfUp),
                        ], $actor);
                    }

                    if ($refundPart->isPositive()) {
                        app(RefundDepositAction::class)($business, $deposit->refresh(), [
                            'cash_account_id' => (int) $data['refund_cash_account_id'],
                            'payment_method_id' => (int) $data['refund_payment_method_id'],
                            'amount' => (string) $refundPart->toScale(4, RoundingMode::HalfUp),
                            'notes' => $data['reason'],
                        ], $actor);
                    }
                }
            }

            $reservations = StockReservation::query()
                ->where('business_id', $businessId)
                ->where('source_type', 'sales_order')
                ->where('source_id', (int) $order->getKey())
                ->where('status', StockReservation::STATUS_ACTIVE)
                ->get();

            foreach ($reservations as $reservation) {
                app(ReleaseStockReservationAction::class)($reservation, [], $actor);
            }

            $order->lines()->update(['awaiting_arrival' => false]);

            $order->update([
                'status' => SalesOrder::STATUS_CANCELLED,
                'cancelled_at' => CarbonImmutable::now(),
                'cancel_reason' => $data['reason'],
            ]);

            AuditLogger::record('sales.order_cancelled', $order, [
                'document_number' => $order->document_number,
                'policy' => $policy,
                'reason' => $data['reason'],
            ], $actor, $businessId);

            return $order->refresh();
        });
    }
}
