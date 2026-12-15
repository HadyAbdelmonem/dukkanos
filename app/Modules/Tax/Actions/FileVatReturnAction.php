<?php

declare(strict_types=1);

namespace App\Modules\Tax\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Tax\Models\VatReturn;
use App\Modules\Tax\Services\VatReturnService;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Files a VAT return (F13.1). Computes the period, then stores
 * the frozen row: a filed return never changes even when
 * documents are later corrected (corrections go in the next
 * period via credit notes). A second filing for the same
 * period is refused.
 */
final class FileVatReturnAction extends Action
{
    public function __construct(
        private readonly VatReturnService $returns,
    ) {}

    protected function handle(mixed ...$args): VatReturn
    {
        /** @var Business $business */
        /** @var CarbonImmutable $periodStart */
        /** @var User $actor */
        [$business, $periodStart, $actor] = $args;

        $existing = VatReturn::query()
            ->where('business_id', $business->getKey())
            ->whereDate('period_start', $periodStart->format('Y-m-d'))
            ->first();

        if ($existing !== null && $existing->status === VatReturn::STATUS_FILED) {
            throw ValidationException::withMessages([
                'period_start' => trans('vat_returns.already_filed'),
            ]);
        }

        $periodEnd = $periodStart->addMonth()->startOfMonth();
        $computed = $this->returns->compute($business, $periodStart, $periodEnd);

        $data = [
            'business_id' => $business->getKey(),
            'period_start' => $periodStart->format('Y-m-d'),
            'period_end' => $periodEnd->format('Y-m-d'),
            'status' => VatReturn::STATUS_FILED,
            'output_vat' => $computed['output']['total'],
            'input_vat' => $computed['input']['total'],
            'carried_forward_in' => $computed['carried_forward_in'],
            'carried_forward_out' => $computed['carried_forward_out'],
            'net_payable' => $computed['net_payable'],
            'breakdown' => $computed,
            'filed_by' => $actor->getKey(),
            'filed_at' => CarbonImmutable::now(),
        ];

        $return = $existing === null
            ? VatReturn::query()->create($data)
            : tap($existing)->update($data);

        AuditLogger::record('tax.vat_return_filed', $return, [
            'period_start' => $periodStart->format('Y-m-d'),
            'net_payable' => $computed['net_payable'],
        ], $actor, (int) $business->getKey());

        return $return;
    }
}
