<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\EmployeeCustody;
use App\Modules\Business\Models\EmployeeCustodySettlement;
use App\Modules\Business\Services\AttachmentService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Settles one custody receipt (F9.7, E9.11). The settlement row
 * IS the posting: one expense receipt posts Dr the receipt's
 * expense category / Cr custody 1421 via explicit legs — the
 * matrix `custody_settled` row posts to the 5200 control
 * account, not the receipt's category, so it cannot express
 * this. No cash moves here; the money was already spent. The
 * same receipt number twice on the same custody is refused,
 * and the amount can never exceed the custody's remaining
 * balance. A receipt photo is attached to the settlement row
 * when one is supplied.
 *
 * @param array{
 *   gl_account_id: int,
 *   amount: string,
 *   description: string,
 *   receipt_number?: string|null,
 *   settled_at: string,
 *   attachment?: UploadedFile|null
 * } $data
 */
final class SettleCustodyAction extends Action
{
    protected function handle(mixed ...$args): EmployeeCustodySettlement
    {
        /** @var Business $business */
        /** @var EmployeeCustody $custody */
        /** @var array{gl_account_id: int, amount: string, description: string, receipt_number?: string|null, settled_at: string, attachment?: UploadedFile|null} $data */
        /** @var User $actor */
        [$business, $custody, $data, $actor] = $args;

        $businessId = (int) $business->getKey();
        $today = CarbonImmutable::now($business->timezone)->toDateString();

        if ((int) $custody->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'custody_id' => trans('custody.custody_not_found'),
            ]);
        }

        if ($custody->status !== EmployeeCustody::STATUS_OPEN) {
            throw ValidationException::withMessages([
                'custody_id' => trans('custody.custody_not_open'),
            ]);
        }

        $amount = BigDecimal::of((string) $data['amount']);

        if ($amount->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'amount' => trans('custody.amount_positive'),
            ]);
        }

        $remaining = BigDecimal::of($custody->remainingAmount());

        if ($amount->isGreaterThan($remaining)) {
            throw ValidationException::withMessages([
                'amount' => trans('custody.settle_exceeds_remaining'),
            ]);
        }

        $category = ChartOfAccount::query()
            ->where('business_id', $businessId)
            ->where('id', (int) $data['gl_account_id'])
            ->first();

        if ($category === null || ! $this->isExpenseCategory($category)) {
            throw ValidationException::withMessages([
                'gl_account_id' => trans('custody.category_invalid'),
            ]);
        }

        if ((string) $data['settled_at'] > $today) {
            throw ValidationException::withMessages([
                'settled_at' => trans('custody.date_not_future'),
            ]);
        }

        if ((string) $data['settled_at'] < $custody->issued_date->toDateString()) {
            throw ValidationException::withMessages([
                'settled_at' => trans('custody.settled_before_issued'),
            ]);
        }

        $receiptNumber = $data['receipt_number'] ?? null;

        if ($receiptNumber !== null && $receiptNumber !== '') {
            $duplicate = EmployeeCustodySettlement::query()
                ->where('custody_id', $custody->getKey())
                ->where('receipt_number', $receiptNumber)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'receipt_number' => trans('custody.receipt_duplicate'),
                ]);
            }
        }

        $custodyAccount = AccountMappingResolver::accountFor($business, 'custody');

        if ($custodyAccount === null) {
            throw ValidationException::withMessages([
                'gl_account_id' => trans('custody.custody_account_missing'),
            ]);
        }

        $at = CarbonImmutable::parse((string) $data['settled_at']);

        $settlement = EmployeeCustodySettlement::query()->create([
            'business_id' => $businessId,
            'custody_id' => $custody->getKey(),
            'gl_account_id' => $category->getKey(),
            'amount' => (string) $amount->toScale(4),
            'description' => (string) $data['description'],
            'receipt_number' => $receiptNumber !== '' ? $receiptNumber : null,
            'settled_at' => $data['settled_at'],
            'created_by' => $actor->getKey(),
        ]);

        $journal = app(PostingService::class)->post(
            $business, 'custody_settlement', (int) $settlement->getKey(),
            (string) $custody->document_number, (string) $business->base_currency, '1', $at,
            [
                ['gl_account_id' => (int) $category->getKey(), 'debit' => (string) $amount->toScale(4), 'credit' => '0.0000'],
                ['gl_account_id' => (int) $custodyAccount->getKey(), 'debit' => '0.0000', 'credit' => (string) $amount->toScale(4)],
            ],
            null,
            $actor,
        );

        $settlement->update(['journal_entry_id' => $journal->getKey()]);

        $attachment = $data['attachment'] ?? null;

        if ($attachment instanceof UploadedFile) {
            app(AttachmentService::class)->store($business, $settlement, $attachment, $actor);
        }

        $custody->update([
            'settled_amount' => BigDecimal::of((string) $custody->settled_amount)
                ->plus($amount)->toScale(4)->__toString(),
        ]);

        $custody->refresh();

        if (BigDecimal::of($custody->remainingAmount())->isZero()) {
            $custody->update(['status' => EmployeeCustody::STATUS_SETTLED]);
        }

        AuditLogger::record('custody.settled', $settlement, [
            'custody_id' => $custody->getKey(),
            'amount' => (string) $amount->toScale(4),
        ], $actor, $businessId);

        return $settlement->fresh();
    }

    /**
     * An expense category is a chart account under 5200 — the
     * 5200 control account itself is valid (F9.3).
     */
    private function isExpenseCategory(ChartOfAccount $account): bool
    {
        $code = (string) $account->code;

        return $code >= '5200' && $code < '5300';
    }
}
