<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Jobs\GenerateReportExport;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\ReportExport;
use App\Modules\Identity\Models\User;
use App\Shared\Dates\DisplayDate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use RuntimeException;

/**
 * Report exports (F10.4, E10.9): CSV/XLSX/PDF of the same
 * `ReportService::run()` output the screen shows, so exported
 * totals are the same numbers (the Phase 10 gate). Small
 * exports generate inline; large ones are queued (D3/D4).
 * The file path is derived from the record's token (D6), so a
 * job retry overwrites the same file — never a duplicate, never
 * cross-tenant. Profit stripping is inherited from run(): the
 * file can never contain a column the requester could not see.
 *
 * @phpstan-type ReportResult array{id: string, basis: string, currency: string, from: string, to: string, branch_id: int|null, columns: list<array{key: string, label: string}>, rows: list<array<string, mixed>>, totals: array<string, string>, note: string|null}
 */
final class ReportExportService
{
    public function __construct(
        private readonly ReportService $reports,
    ) {}

    public function queueThreshold(): int
    {
        return (int) config('reports.export_queue_threshold', 1000);
    }

    public function expiryHours(): int
    {
        return (int) config('reports.export_expiry_hours', 24);
    }

    /**
     * Create the export record, run the runner once to count
     * rows, then generate inline or queue the job (D3).
     */
    public function request(Business $business, string $reportId, string $format, string $from, string $to, ?int $branchId, User $requester, ?int $accountId = null): ReportExport
    {
        $export = ReportExport::query()->create([
            'business_id' => $business->getKey(),
            'requested_by' => $requester->getKey(),
            'report_id' => $reportId,
            'format' => $format,
            'params' => ['from' => $from, 'to' => $to, 'branch_id' => $branchId, 'account_id' => $accountId],
            'status' => ReportExport::STATUS_PENDING,
            'token' => Str::random(48),
            'expires_at' => now()->addHours($this->expiryHours()),
        ]);

        try {
            $result = $this->runFor($export);
        } catch (\Throwable $e) {
            // A runner failure at request time leaves a failed
            // record (with the error) instead of a pending row
            // that would wait forever.
            $export->update([
                'status' => ReportExport::STATUS_FAILED,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }

        $rowCount = count($result['rows']);

        if ($rowCount <= $this->queueThreshold()) {
            $export->update(['status' => ReportExport::STATUS_PROCESSING]);
            $this->writeFile($export, $result);
            $export->update([
                'status' => ReportExport::STATUS_READY,
                'row_count' => $rowCount,
            ]);

            return $export->fresh();
        }

        GenerateReportExport::dispatch($export->getKey());
        $export->update(['status' => ReportExport::STATUS_PROCESSING]);

        return $export->fresh();
    }

    /**
     * Generate the file for an export (the queue job's work, or
     * a re-generation). Runs the runner with the STORED params
     * and the STORED requesting user, so the content is exactly
     * what that user was allowed to see at request time. Throws
     * on failure — the caller marks the record failed.
     */
    public function generate(ReportExport $export): ReportExport
    {
        $export->update(['status' => ReportExport::STATUS_PROCESSING]);

        $result = $this->runFor($export);
        $this->writeFile($export, $result);

        $export->update([
            'status' => ReportExport::STATUS_READY,
            'row_count' => count($result['rows']),
        ]);

        return $export->fresh();
    }

    /** @return ReportResult */
    public function runFor(ReportExport $export): array
    {
        $business = $export->business;
        $requester = $export->requester;

        if ($requester === null) {
            throw new RuntimeException('The requesting user no longer exists.');
        }

        $params = $export->params;

        $result = $this->reports->run(
            $business,
            $export->report_id,
            $params['from'],
            $params['to'],
            $params['branch_id'] ?? null,
            $requester,
            $params['account_id'] ?? null,
            false, // exports are never row-capped
        );

        // A report that declares a closing balance (the general
        // ledger) gets it as the last row of the file, so the
        // export ends where the screen ends.
        if (isset($result['closing']) && is_array($result['closing'])) {
            $row = array_fill_keys(array_column($result['columns'], 'key'), null);
            $row['kind'] = 'total';
            $firstKey = $result['columns'][0]['key'] ?? null;
            if ($firstKey !== null) {
                $row[$firstKey] = $result['closing']['label'];
            }
            if (array_key_exists('balance', $row)) {
                $row['balance'] = $result['closing']['value'];
            }
            $result['rows'][] = $row;
        }

        return $result;
    }

    public function storagePath(ReportExport $export): string
    {
        return "report-exports/{$export->business_id}/{$export->token}.{$export->format}";
    }

    public function filename(ReportExport $export): string
    {
        $params = $export->params;

        return "{$export->report_id}-{$params['from']}_to_{$params['to']}.{$export->format}";
    }

    /**
     * The public shape for API responses: the record plus the
     * URLs the UI polls/downloads from.
     *
     * @return array{id: int, report_id: string, format: string, status: string, row_count: int|null, expires_at: string, download_url: string|null, status_url: string}
     */
    public function present(ReportExport $export): array
    {
        return [
            'id' => (int) $export->getKey(),
            'report_id' => $export->report_id,
            'format' => $export->format,
            'status' => $export->status,
            'row_count' => $export->row_count,
            'expires_at' => $export->expires_at->toJSON(),
            'download_url' => $export->isReady()
                ? route('businesses.report-exports.download', ['business' => $export->business_id, 'export' => $export->getKey()])
                : null,
            'status_url' => route('businesses.report-exports.show', ['business' => $export->business_id, 'export' => $export->getKey()]),
        ];
    }

    /** @param ReportResult $result */
    private function writeFile(ReportExport $export, array $result): void
    {
        $path = $this->storagePath($export);

        $tmp = match ($export->format) {
            ReportExport::FORMAT_CSV => $this->writeCsvTemp($result),
            ReportExport::FORMAT_XLSX => $this->writeXlsxTemp($result),
            ReportExport::FORMAT_PDF => $this->writePdfTemp($export, $result),
            default => throw new InvalidArgumentException("Unknown export format: {$export->format}"),
        };

        Storage::disk('local')->put($path, file_get_contents($tmp) ?: '');
        unlink($tmp);

        $export->update(['stored_path' => $path]);
    }

    /** @param ReportResult $result */
    private function writeCsvTemp(array $result): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'dukkanos-export-').'.csv';
        $out = fopen($tmp, 'w');

        if ($out === false) {
            throw new RuntimeException('Could not open a temp file for the CSV export.');
        }

        // UTF-8 BOM so Excel detects Arabic text correctly.
        fwrite($out, "\xEF\xBB\xBF");

        fputcsv($out, array_column($result['columns'], 'label'));

        foreach ($result['rows'] as $row) {
            fputcsv($out, $this->rowCells($result, $row));
        }

        $this->writeTotalsRowCsv($out, $result);

        fclose($out);

        return $tmp;
    }

    /** @param ReportResult $result */
    private function writeXlsxTemp(array $result): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($result['id']);

        $rowNumber = 1;
        foreach ($result['columns'] as $index => $column) {
            $sheet->setCellValueExplicit([$index + 1, $rowNumber], $column['label'], DataType::TYPE_STRING);
        }

        $rowNumber = 2;
        foreach ($result['rows'] as $row) {
            foreach ($this->rowCells($result, $row) as $index => $value) {
                $sheet->setCellValueExplicit([$index + 1, $rowNumber], $value, DataType::TYPE_STRING);
            }
            $rowNumber++;
        }

        $totals = $this->totalsCells($result);
        if ($totals !== []) {
            foreach ($totals as $index => $value) {
                $sheet->setCellValueExplicit([$index + 1, $rowNumber], $value, DataType::TYPE_STRING);
            }
        }

        $tmp = tempnam(sys_get_temp_dir(), 'dukkanos-export-').'.xlsx';
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($tmp);

        return $tmp;
    }

    /**
     * Render the PDF with mPDF (F10.4). mPDF shapes Arabic
     * correctly (dompdf 3.1 was tried first and renders Arabic
     * reversed and unshaped — see docs/phase10/04-f10.4-plan.md
     * §1). The font is XB Riyaz, bundled with mPDF itself
     * (vendor/mpdf/mpdf/ttfonts/XB Riyaz.ttf + XB RiyazBd.ttf,
     * OFL) — mPDF's own defaults already register it as
     * 'xbriyaz' with useOTL, so no font files are versioned
     * with the app: the GitHub snapshot transport carries
     * UTF-8 text only and cannot push binary font files.
     * The system's Noto Sans Arabic was tried first and mPDF
     * 8.3 refuses it ("contains MarkGlyphSets - Not tested
     * yet"). The same font is used on every machine, so the
     * output is identical locally, in CI and on the VPS.
     *
     * @param  ReportResult  $result
     */
    private function writePdfTemp(ReportExport $export, array $result): string
    {
        $business = $export->business;

        $html = view('business.reports.export-pdf', [
            'title' => trans('reports.title_'.$result['id']),
            'period' => DisplayDate::period($result['from'], $result['to']),
            'currency' => $result['currency'],
            'basisLabel' => trans('reports.basis_'.$result['basis']),
            'note' => $result['note'],
            'columns' => $result['columns'],
            'rows' => $result['rows'],
            'totals' => $this->totalsCells($result),
            'businessName' => $business->name,
        ])->render();

        $defaultConfig = (new ConfigVariables)->getDefaults();
        $fontDirs = $defaultConfig['fontDir'];

        $defaultFontData = (new FontVariables)->getDefaults()['fontdata'];

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4-L',
            'default_font' => 'xbriyaz',
            'fontDir' => $fontDirs,
            'fontdata' => $defaultFontData,
        ]);
        $mpdf->WriteHTML($html);

        $tmp = tempnam(sys_get_temp_dir(), 'dukkanos-export-').'.pdf';
        $mpdf->Output($tmp, Destination::FILE);

        return $tmp;
    }

    /**
     * One row of export cells, in column order. A null cell
     * means "hidden by permission" on screen — it stays empty
     * here, never a zero and never the hidden value.
     *
     * @param  ReportResult  $result
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function rowCells(array $result, array $row): array
    {
        $cells = [];
        foreach ($result['columns'] as $column) {
            $value = $row[$column['key']] ?? null;
            // Display only: ISO date/datetime cells print as
            // dd/mm/yyyy (+ time); the runner rows the screen
            // consumes keep their ISO values.
            $cells[] = $value === null ? '' : DisplayDate::cell($value);
        }

        return $cells;
    }

    /**
     * The totals row, in column order — first cell is the
     * "totals" label, other cells carry their total or stay
     * empty. Empty when the runner declared no totals.
     *
     * @param  ReportResult  $result
     * @return list<string>
     */
    private function totalsCells(array $result): array
    {
        if ($result['totals'] === []) {
            return [];
        }

        $cells = [];
        foreach ($result['columns'] as $index => $column) {
            if ($index === 0) {
                $cells[] = trans('reports.totals');
            } else {
                $cells[] = DisplayDate::cell($result['totals'][$column['key']] ?? '');
            }
        }

        return $cells;
    }

    /**
     * @param  resource  $out
     * @param  ReportResult  $result
     */
    private function writeTotalsRowCsv($out, array $result): void
    {
        $totals = $this->totalsCells($result);

        if ($totals !== []) {
            fputcsv($out, $totals);
        }
    }
}
