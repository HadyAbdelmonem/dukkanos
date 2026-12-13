<?php

declare(strict_types=1);

namespace App\Modules\Tax\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Tax\Models\StampDutyAssessment;
use App\Modules\Tax\Models\StampDutyRemittance;
use App\Modules\Tax\Models\VatReturn;
use App\Modules\Tax\Models\WithholdingDeduction;
use App\Modules\Tax\Models\WithholdingRemittance;
use App\Shared\Dates\DisplayDate;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The tax report runners (F13.5): the three tax reports in
 * the F10.2 report library shape (columns, rows, totals,
 * note), so the F10.4 export flow (CSV/XLSX/PDF) renders
 * them exactly as the screen shows them. Every total is
 * computed from the same source documents the features
 * themselves use — the export can never disagree with the
 * screen. Estimates and incomplete data are named in the
 * note, never hidden.
 *
 * @phpstan-type ReportResult array{columns: list<array{key: string, label: string}>, rows: list<array<string, mixed>>, totals: array<string, string|null>, note: string|null}
 */
final class TaxReportService
{
    public function __construct(
        private readonly VatReturnService $returns,
    ) {}

    /** @return ReportResult */
    public function vatReturn(Business $business, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $computed = $this->returns->compute($business, $start, $end);
        $breakdown = $computed['class_breakdown'];

        $rows = [];

        foreach ($computed['output']['by_rate'] as $bucket) {
            $rows[] = [
                'section' => 'output',
                'source' => 'sales',
                'rate' => $bucket['rate'] ?? '—',
                'label' => $bucket['label'],
                'net' => $bucket['net'],
                'tax' => $bucket['tax'],
            ];
        }

        foreach ($computed['input']['by_rate'] as $bucket) {
            $rows[] = [
                'section' => 'input',
                'source' => 'purchases',
                'rate' => $bucket['rate'] ?? '—',
                'label' => $bucket['label'],
                'net' => $bucket['net'],
                'tax' => $bucket['tax'],
            ];
        }

        foreach (['output', 'input'] as $side) {
            foreach (['standard', 'exempt', 'zero_rated', 'unclassified'] as $class) {
                $rows[] = [
                    'section' => 'class_breakdown',
                    'source' => $side,
                    'rate' => '—',
                    'label' => $class,
                    'net' => $breakdown[$side][$class]['net'],
                    'tax' => $breakdown[$side][$class]['tax'],
                ];
            }
        }

        $rows[] = [
            'section' => 'carry_forward',
            'source' => 'article_22',
            'rate' => '—',
            'label' => 'carried in',
            'net' => '—',
            'tax' => $computed['carried_forward_in'],
        ];
        $rows[] = [
            'section' => 'carry_forward',
            'source' => 'article_22',
            'rate' => '—',
            'label' => 'carried out',
            'net' => '—',
            'tax' => $computed['carried_forward_out'],
        ];
        $rows[] = [
            'section' => 'gl',
            'source' => 'gl',
            'rate' => '—',
            'label' => 'vat output (2410)',
            'net' => '—',
            'tax' => $computed['gl']['output'],
        ];
        $rows[] = [
            'section' => 'gl',
            'source' => 'gl',
            'rate' => '—',
            'label' => 'vat input (1510)',
            'net' => '—',
            'tax' => $computed['gl']['input'],
        ];
        $rows[] = [
            'section' => 'difference',
            'source' => 'reconciliation',
            'rate' => '—',
            'label' => 'output difference',
            'net' => '—',
            'tax' => $computed['differences']['output'],
        ];
        $rows[] = [
            'section' => 'difference',
            'source' => 'reconciliation',
            'rate' => '—',
            'label' => 'input difference',
            'net' => '—',
            'tax' => $computed['differences']['input'],
        ];

        $filed = VatReturn::query()
            ->where('business_id', $business->getKey())
            ->whereDate('period_start', $start->format('Y-m-d'))
            ->first();

        $note = 'Due '.DisplayDate::cell($computed['due_date']).'. '
            .($filed !== null ? 'Filed.' : 'Not filed yet.').' '
            .($breakdown['estimated']
                ? 'ESTIMATED: '.$breakdown['estimated_lines'].' line(s) have no tax-class snapshot — their class was derived from the product\'s current tax class.'
                : 'All lines carry a tax-class snapshot.')
            .($breakdown['unclassified_lines'] > 0
                ? ' '.$breakdown['unclassified_lines'].' expense line(s) are unclassified (expenses have no lines).'
                : '');

        return [
            'columns' => [
                ['key' => 'section', 'label' => 'Section'],
                ['key' => 'source', 'label' => 'Source'],
                ['key' => 'rate', 'label' => 'Rate'],
                ['key' => 'label', 'label' => 'Label'],
                ['key' => 'net', 'label' => 'Net'],
                ['key' => 'tax', 'label' => 'Tax'],
            ],
            'rows' => $rows,
            'totals' => [
                'output_tax' => $computed['output']['total'],
                'input_tax' => $computed['input']['total'],
                'net_payable' => $computed['net_payable'],
                'reconciled' => $computed['reconciled'] ? 'yes' : 'no',
            ],
            'note' => $note,
        ];
    }

    /** @return ReportResult */
    public function form41(Business $business, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $deductions = WithholdingDeduction::query()
            ->where('business_id', $business->getKey())
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->orderBy('id')
            ->get();

        $rows = [];
        $byCategory = [];
        $totalWithheld = BigDecimal::zero();
        $totalBase = BigDecimal::zero();

        foreach ($deductions as $deduction) {
            $party = $deduction->party_type === 'customer'
                ? Customer::query()->find($deduction->party_id)
                : Supplier::query()->find($deduction->party_id);

            $rows[] = [
                'party' => $party === null ? '—' : (string) $party->name,
                'tax_id' => $party === null ? '—' : ($party->tax_id ?? '—'),
                'party_type' => $deduction->party_type,
                'category' => $deduction->category,
                'base_amount' => $deduction->base_amount,
                'rate' => $deduction->rate,
                'withheld_amount' => $deduction->withheld_amount,
                'certificate_number' => $deduction->certificate_number ?? '—',
                'status' => $deduction->status,
                'created_at' => $deduction->created_at?->format('Y-m-d') ?? '—',
            ];

            $byCategory[$deduction->category] = ($byCategory[$deduction->category] ?? BigDecimal::zero())
                ->plus(BigDecimal::of($deduction->withheld_amount));
            $totalWithheld = $totalWithheld->plus(BigDecimal::of($deduction->withheld_amount));
            $totalBase = $totalBase->plus(BigDecimal::of($deduction->base_amount));
        }

        $remitted = WithholdingRemittance::query()
            ->where('business_id', $business->getKey())
            ->where('period_start', '>=', $start->format('Y-m-d'))
            ->where('period_start', '<', $end->format('Y-m-d'))
            ->sum('total_amount');

        $note = 'The data for the quarterly Form 41 filing (Income Tax Law 91/2005, Art. 59). '
            .'The layout must be confirmed against the ETA portal\'s current Form 41 template before filing — '
            .'this export is the filing data, not the filing itself. '
            .'Withheld by category: '.implode(', ', array_map(
                fn (string $category, BigDecimal $amount): string => $category.' '.((string) $amount->toScale(4)),
                array_keys($byCategory),
                array_values($byCategory),
            )).'.';

        return [
            'columns' => [
                ['key' => 'party', 'label' => 'Party'],
                ['key' => 'tax_id', 'label' => 'Tax ID'],
                ['key' => 'party_type', 'label' => 'Party type'],
                ['key' => 'category', 'label' => 'Category'],
                ['key' => 'base_amount', 'label' => 'Base'],
                ['key' => 'rate', 'label' => 'Rate'],
                ['key' => 'withheld_amount', 'label' => 'Withheld'],
                ['key' => 'certificate_number', 'label' => 'Certificate'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'created_at', 'label' => 'Date'],
            ],
            'rows' => $rows,
            'totals' => [
                'deductions' => (string) count($rows),
                'total_base' => (string) $totalBase->toScale(4),
                'total_withheld' => (string) $totalWithheld->toScale(4),
                'total_remitted' => (string) BigDecimal::of((string) $remitted)->toScale(4),
            ],
            'note' => $note,
        ];
    }

    /** @return ReportResult */
    public function stampDuty(Business $business, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $assessments = StampDutyAssessment::query()
            ->where('business_id', $business->getKey())
            ->where('period_start', '>=', $start->format('Y-m-d'))
            ->where('period_start', '<', $end->format('Y-m-d'))
            ->orderBy('id')
            ->get();

        $rows = [];
        $totalDuty = BigDecimal::zero();
        $totalBase = BigDecimal::zero();

        foreach ($assessments as $assessment) {
            $rows[] = [
                'document_type' => $assessment->document_type,
                'document_id' => $assessment->document_id !== null ? (string) $assessment->document_id : '—',
                'reference' => $assessment->reference ?? '—',
                'base_amount' => $assessment->base_amount,
                'duty_amount' => $assessment->duty_amount,
                'status' => $assessment->status,
                'period_start' => $assessment->period_start->format('Y-m-d'),
                'remitted_at' => $assessment->remitted_at?->format('Y-m-d') ?? '—',
            ];

            $totalDuty = $totalDuty->plus(BigDecimal::of($assessment->duty_amount));
            $totalBase = $totalBase->plus(BigDecimal::of($assessment->base_amount));
        }

        $remitted = StampDutyRemittance::query()
            ->where('business_id', $business->getKey())
            ->where('period_start', '>=', $start->format('Y-m-d'))
            ->where('period_start', '<', $end->format('Y-m-d'))
            ->sum('total_amount');

        return [
            'columns' => [
                ['key' => 'document_type', 'label' => 'Document type'],
                ['key' => 'document_id', 'label' => 'Document'],
                ['key' => 'reference', 'label' => 'Reference'],
                ['key' => 'base_amount', 'label' => 'Base'],
                ['key' => 'duty_amount', 'label' => 'Duty'],
                ['key' => 'status', 'label' => 'Status'],
                ['key' => 'period_start', 'label' => 'Period'],
                ['key' => 'remitted_at', 'label' => 'Remitted'],
            ],
            'rows' => $rows,
            'totals' => [
                'assessments' => (string) count($rows),
                'total_base' => (string) $totalBase->toScale(4),
                'total_duty' => (string) $totalDuty->toScale(4),
                'total_remitted' => (string) BigDecimal::of((string) $remitted)->toScale(4),
            ],
            'note' => 'The monthly stamp-duty assessments (Stamp Tax Law 111/1980) and their remittance. A reversed assessment stays listed with its status — it is not deleted.',
        ];
    }
}
