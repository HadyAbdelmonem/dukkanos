<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\MatrixPostingService;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\EmployeeCustody;
use App\Modules\Business\Services\EmployeeLedgerService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Issues a custody to an employee (F9.7, E9.11). The record IS
 * the posting: the journal (Dr custody 1421 / Cr the source
 * account, matrix `custody_given`) and the cash movement OUT
 * land in the same transaction as the row, so a custody never
 * exists without its posting. The source account must be an
 * active cashbox or bank in the base currency, and the
 * employee's custody balance + the amount must not exceed the
 * `employee_custody_limit` when the business set one.
 *
 * @param array{
 *   employee_id: int,
 *   cash_account_id: int,
 *   amount: string,
 *   issued_date: string,
 *   purpose?: string|null,
 *   notes?: string|null
 * } $data
 */
final class IssueCustodyAction extends Action
{
    public function __construct(
        private readonly EmployeeLedgerService $ledger,
    ) {}

    protected function handle(mixed ...$args): EmployeeCustody
    {
        /** @var Business $business */
        /** @var array{employee_id: int, cash_account_id: int, amount: string, issued_date: string, purpose?: string|null, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();
        $today = CarbonImmutable::now($business->timezone)->toDateString();

        $employee = User::query()->where('id', (int) $data['employee_id'])->first();

        if ($employee === null) {
            throw ValidationException::withMessages([
                'employee_id' => trans('custody.employee_not_found'),
            ]);
        }

        if (! $this->isMember($business, $employee)) {
            throw ValidationException::withMessages([
                'employee_id' => trans('custody.employee_not_member'),
            ]);
        }

        $account = CashAccount::query()
            ->where('business_id', $businessId)
            ->where('id', (int) $data['cash_account_id'])
            ->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('custody.account_not_found'),
            ]);
        }

        if (! in_array($account->type, [CashAccount::TYPE_CASHBOX, CashAccount::TYPE_BANK], true)) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('custody.account_type_invalid'),
            ]);
        }

        if ($account->status !== CashAccount::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('custody.account_not_active'),
            ]);
        }

        if ((string) $account->currency !== (string) $business->base_currency) {
            throw ValidationException::withMessages([
                'cash_account_id' => trans('custody.account_currency_mismatch'),
            ]);
        }

        $amount = BigDecimal::of((string) $data['amount']);

        if ($amount->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'amount' => trans('custody.amount_positive'),
            ]);
        }

        $limit = $business->settings?->employee_custody_limit;

        if ($limit !== null) {
            $balance = BigDecimal::of($this->ledger->custodyBalance($business, $employee));

            if ($balance->plus($amount)->isGreaterThan(BigDecimal::of((string) $limit))) {
                throw ValidationException::withMessages([
                    'amount' => trans('custody.custody_limit_exceeded'),
                ]);
            }
        }

        if ((string) $data['issued_date'] > $today) {
            throw ValidationException::withMessages([
                'issued_date' => trans('custody.date_not_future'),
            ]);
        }

        $documentNumber = app(DocumentNumberService::class)->next($businessId, null, 'employee_custody', 'CUS-', 4);
        $at = CarbonImmutable::parse((string) $data['issued_date']);

        // The custody row first, so the journal can point at it
        // (the F9.5 cheque pattern) — the record IS the posting.
        $custody = EmployeeCustody::query()->create([
            'business_id' => $businessId,
            'employee_id' => $employee->getKey(),
            'cash_account_id' => $account->getKey(),
            'document_number' => $documentNumber,
            'amount' => (string) $amount->toScale(4),
            'issued_date' => $data['issued_date'],
            'purpose' => $data['purpose'] ?? null,
            'status' => EmployeeCustody::STATUS_OPEN,
            'settled_amount' => '0.0000',
            'returned_amount' => '0.0000',
            'created_by' => $actor->getKey(),
            'notes' => $data['notes'] ?? null,
        ]);

        $journal = app(MatrixPostingService::class)->post(
            $business, 'custody_given', $account->type === CashAccount::TYPE_BANK ? 'bank' : 'cash', null,
            (string) $amount->toScale(4), (string) $account->currency, '1', $at,
            'employee_custody', (int) $custody->getKey(), $documentNumber, $actor, $account->branch_id,
        );

        $custody->update(['issue_journal_entry_id' => $journal->getKey()]);

        app(RecordCashMovementAction::class)(
            $business, $account, CashAccountMovement::DIRECTION_OUT,
            (string) $amount->toScale(4), (string) $account->currency, 'employee_custody_issue',
            'employee_custody', (int) $custody->getKey(),
            $documentNumber,
            ['counterparty_id' => (int) $employee->getKey(), 'counterparty_type' => 'user', 'transaction_at' => $at],
            $actor,
        );

        AuditLogger::record('custody.issued', $custody, [
            'employee_id' => $employee->getKey(),
            'amount' => (string) $amount->toScale(4),
        ], $actor, $businessId);

        return $custody;
    }

    private function isMember(Business $business, User $employee): bool
    {
        return BusinessMember::query()
            ->where('business_id', $business->getKey())
            ->where('user_id', $employee->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->exists();
    }
}
