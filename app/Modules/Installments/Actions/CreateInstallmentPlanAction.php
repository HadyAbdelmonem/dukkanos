<?php

declare(strict_types=1);

namespace App\Modules\Installments\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Installments\Models\InstallmentPlan;
use App\Modules\Installments\Services\InstallmentScheduleService;
use App\Modules\Payments\Actions\RecordPaymentAction;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use App\Modules\Sales\Models\SalesInvoice;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates an installment plan (F15.1) on a POSTED sales
 * invoice: the contract balance is the invoice's outstanding
 * minus the down payment, and the schedule covers that
 * balance in equal installments (the last absorbs the
 * rounding remainder). The down payment is recorded at
 * creation as a receipt allocating to the invoice, so the
 * GL and the statement stay consistent. The plan snapshots
 * the business late-fee policy (0 by default — no interest,
 * no fees until Hady approves a policy). One active plan
 * per invoice.
 *
 * @param  array{sales_invoice_id: int, down_payment_amount?: string|null, payment_method_id?: int|null, cash_account_id?: int|null, installment_count: int, interval?: string|null, start_date?: string|null, guarantor_name?: string|null, guarantor_phone?: string|null, guarantor_national_id?: string|null, notes?: string|null}  $data
 */
final class CreateInstallmentPlanAction extends Action
{
    protected function handle(mixed ...$args): InstallmentPlan
    {
        /** @var Business $business */
        /** @var array{sales_invoice_id: int, down_payment_amount?: string|null, payment_method_id?: int|null, cash_account_id?: int|null, installment_count: int, interval?: string|null, start_date?: string|null, guarantor_name?: string|null, guarantor_phone?: string|null, guarantor_national_id?: string|null, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        $invoice = SalesInvoice::query()
            ->where('business_id', $businessId)
            ->find((int) $data['sales_invoice_id']);

        if ($invoice === null) {
            throw ValidationException::withMessages([
                'sales_invoice_id' => trans('installments.invoice_foreign'),
            ]);
        }

        if (! $invoice->isPosted()) {
            throw ValidationException::withMessages([
                'sales_invoice_id' => trans('installments.invoice_not_posted'),
            ]);
        }

        if (InstallmentPlan::query()
            ->where('business_id', $businessId)
            ->where('sales_invoice_id', $invoice->getKey())
            ->where('status', InstallmentPlan::STATUS_ACTIVE)
            ->exists()) {
            throw ValidationException::withMessages([
                'sales_invoice_id' => trans('installments.plan_exists'),
            ]);
        }

        $resolved = AllocatableDocumentRegistry::resolve($business, 'sales_invoice', (int) $invoice->getKey());

        if ($resolved === null) {
            throw ValidationException::withMessages([
                'sales_invoice_id' => trans('installments.invoice_foreign'),
            ]);
        }

        $outstanding = BigDecimal::of($resolved['outstanding']);
        $downPayment = BigDecimal::of((string) ($data['down_payment_amount'] ?? '0'));

        if ($downPayment->isNegative()) {
            throw ValidationException::withMessages([
                'down_payment_amount' => trans('installments.down_payment_negative'),
            ]);
        }

        if ($downPayment->isGreaterThanOrEqualTo($outstanding)) {
            throw ValidationException::withMessages([
                'down_payment_amount' => trans('installments.down_payment_too_large'),
            ]);
        }

        $balance = $outstanding->minus($downPayment)->toScale(4, RoundingMode::HalfUp);

        if ($balance->isLessThanOrEqualTo(BigDecimal::zero())) {
            throw ValidationException::withMessages([
                'sales_invoice_id' => trans('installments.invoice_no_balance'),
            ]);
        }

        $count = (int) $data['installment_count'];
        $interval = ($data['interval'] ?? InstallmentPlan::INTERVAL_MONTHLY) !== '' ? (string) ($data['interval'] ?? InstallmentPlan::INTERVAL_MONTHLY) : InstallmentPlan::INTERVAL_MONTHLY;

        if (! in_array($interval, InstallmentPlan::INTERVALS, true)) {
            throw ValidationException::withMessages([
                'interval' => trans('installments.interval_invalid'),
            ]);
        }

        $startDate = isset($data['start_date']) && $data['start_date'] !== ''
            ? CarbonImmutable::parse((string) $data['start_date'])
            : CarbonImmutable::today();

        $settings = $business->settings;
        $lateFeePercent = (string) ($settings->late_fee_percent ?? '0.00');
        $lateFeeGraceDays = (int) ($settings->late_fee_grace_days ?? 0);

        return DB::transaction(function () use ($business, $businessId, $invoice, $data, $actor, $downPayment, $balance, $count, $interval, $startDate, $lateFeePercent, $lateFeeGraceDays): InstallmentPlan {
            $downPaymentId = null;

            if ($downPayment->isPositive()) {
                if (($data['payment_method_id'] ?? null) === null || ($data['cash_account_id'] ?? null) === null) {
                    throw ValidationException::withMessages([
                        'down_payment_amount' => trans('installments.down_payment_needs_account'),
                    ]);
                }

                $payment = app(RecordPaymentAction::class)($business, [
                    'payment_type' => 'receipt',
                    'party_type' => 'customer',
                    'party_id' => $invoice->customer_id,
                    'total_amount' => (string) $downPayment->toScale(4, RoundingMode::HalfUp),
                    'currency' => (string) $invoice->currency,
                    'payment_date' => CarbonImmutable::today()->toDateString(),
                    'notes' => trans('installments.down_payment_note', ['number' => $invoice->document_number]),
                ], [[
                    'payment_method_id' => (int) $data['payment_method_id'],
                    'cash_account_id' => (int) $data['cash_account_id'],
                    'amount' => (string) $downPayment->toScale(4, RoundingMode::HalfUp),
                ]], [[
                    'allocatable_type' => 'sales_invoice',
                    'allocatable_id' => (string) $invoice->getKey(),
                    'allocated_amount' => (string) $downPayment->toScale(4, RoundingMode::HalfUp),
                ]], 'ins-down-'.(string) Str::uuid(), $actor);

                $downPaymentId = (int) $payment->getKey();
            }

            $plan = InstallmentPlan::create([
                'business_id' => $businessId,
                'customer_id' => $invoice->customer_id,
                'sales_invoice_id' => $invoice->getKey(),
                'guarantor_name' => $data['guarantor_name'] ?? null,
                'guarantor_phone' => $data['guarantor_phone'] ?? null,
                'guarantor_national_id' => $data['guarantor_national_id'] ?? null,
                'down_payment_amount' => (string) $downPayment->toScale(4, RoundingMode::HalfUp),
                'down_payment_payment_id' => $downPaymentId,
                'total_amount' => (string) $balance,
                'installment_count' => $count,
                'interval' => $interval,
                'start_date' => $startDate,
                'late_fee_percent' => $lateFeePercent,
                'late_fee_grace_days' => $lateFeeGraceDays,
                'status' => InstallmentPlan::STATUS_ACTIVE,
                'restructure_count' => 0,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->getKey(),
            ]);

            $schedule = app(InstallmentScheduleService::class)->generate($balance, $count, $interval, $startDate);

            foreach ($schedule as $row) {
                $plan->rows()->create([
                    'number' => $row['number'],
                    'due_date' => $row['due_date'],
                    'amount' => $row['amount'],
                    'fee_amount' => '0.0000',
                    'waived_fee_amount' => '0.0000',
                    'status' => 'pending',
                ]);
            }

            AuditLogger::record('installments.plan_created', $plan, [
                'sales_invoice_id' => $invoice->getKey(),
                'document_number' => $invoice->document_number,
                'total_amount' => (string) $balance,
                'installment_count' => $count,
                'down_payment_amount' => (string) $downPayment->toScale(4, RoundingMode::HalfUp),
            ], $actor, $businessId);

            return $plan;
        });
    }
}
