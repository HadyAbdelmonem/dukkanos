<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Services\DayCloseService;
use App\Modules\Identity\Models\User;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes one movement to the canonical ledger
 * (F5.7) — the seam every money producer
 * calls (payments, transfers, expenses,
 * sales). It does NOT post the journal:
 * the GL posting is the caller's job, in
 * the same transaction. The negative-balance
 * policy (E5.13) is enforced under a row
 * lock on the account, so two simultaneous
 * outflows cannot both pass on a stale
 * balance.
 *
 * @param  array{counterparty_id?: int|null, counterparty_type?: string|null, payment_method_id?: int|null, external_reference?: string|null, transaction_at?: CarbonImmutable|null, notes?: string|null}  $meta
 */
final class RecordCashMovementAction extends Action
{
    protected function handle(mixed ...$args): CashAccountMovement
    {
        /** @var Business $business */
        /** @var CashAccount $account */
        /** @var User $actor */
        [$business, $account, $direction, $amount, $currency, $movementType, $sourceType, $sourceId, $sourceNumber, $meta, $actor] = $args;

        if ((int) $account->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('cash_account_movements.account_foreign'),
            ]);
        }

        if ($account->status !== CashAccount::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('cash_account_movements.account_not_active'),
            ]);
        }

        if (! in_array($movementType, CashAccountMovement::TYPES, true)) {
            throw ValidationException::withMessages([
                'movement_type' => trans('cash_account_movements.movement_type_unknown'),
            ]);
        }

        $value = BigDecimal::of($amount);

        if (! $value->isPositive()) {
            throw ValidationException::withMessages([
                'amount' => trans('cash_account_movements.amount_positive'),
            ]);
        }

        if ($currency !== $account->currency) {
            throw ValidationException::withMessages([
                'currency' => trans('cash_account_movements.currency_mismatch'),
            ]);
        }

        // The day-lock guard (F9.8, D6): a movement dated on a locked
        // day needs day_close.post_backdated. It runs at the top of
        // handle() — inside the base Action's transaction — so an
        // override audit commits with the movement, while a refusal
        // audit rolls back with the refused movement (the codebase's
        // refusal rule; the override is the E9.13 evidence).
        app(DayCloseService::class)->assertNotLockedOrAllowed(
            $business,
            $meta['transaction_at'] ?? CarbonImmutable::now(),
            $actor,
        );

        $signed = $direction === CashAccountMovement::DIRECTION_IN
            ? (string) $value->toScale(4)
            : (string) $value->negated()->toScale(4);

        return DB::transaction(function () use ($business, $account, $direction, $signed, $currency, $movementType, $sourceType, $sourceId, $sourceNumber, $meta, $actor): CashAccountMovement {
            // The lock serializes concurrent outflows on this account:
            // the second writer sees the first one's movement.
            $locked = CashAccount::query()->lockForUpdate()->findOrFail($account->getKey());

            if ($direction === CashAccountMovement::DIRECTION_OUT && ! $locked->overdraft_allowed) {
                $balance = BigDecimal::of(CashAccountMovement::balanceFor($locked));

                if ($balance->plus(BigDecimal::of($signed))->isNegative()) {
                    throw ValidationException::withMessages([
                        'amount' => trans('cash_account_movements.negative_balance_refused'),
                    ]);
                }
            }

            $movement = CashAccountMovement::create([
                'business_id' => $business->getKey(),
                'branch_id' => $account->branch_id,
                'cash_account_id' => $account->getKey(),
                // The sequence is business-wide (branch null): the
                // movement number is unique per business, and a
                // per-branch sequence would issue the same MOV-0001
                // in two branches. (The same latent collision
                // exists for PAY/JV numbers when a document carries
                // a branch — recorded as a residual in the plan.)
                'movement_number' => app(DocumentNumberService::class)->next(
                    (int) $business->getKey(),
                    null,
                    'cash_movement',
                    'MOV-',
                ),
                'direction' => $direction,
                'signed_amount' => $signed,
                'currency' => $currency,
                'movement_type' => $movementType,
                'source_type' => $sourceType,
                'source_id' => (string) $sourceId,
                'source_number' => $sourceNumber,
                'counterparty_id' => $meta['counterparty_id'] ?? null,
                'counterparty_type' => $meta['counterparty_type'] ?? null,
                'payment_method_id' => $meta['payment_method_id'] ?? null,
                'external_reference' => $meta['external_reference'] ?? null,
                'transaction_at' => $meta['transaction_at'] ?? CarbonImmutable::now(),
                'recorded_at' => CarbonImmutable::now(),
                'posting_status' => CashAccountMovement::STATUS_POSTED,
                'created_by' => $actor->getKey(),
                'notes' => $meta['notes'] ?? null,
            ]);

            return $movement;
        });
    }
}
