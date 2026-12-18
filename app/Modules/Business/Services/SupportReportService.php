<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\SupportReport;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * The in-app bug report (F12.14). A report is stored in-app (the
 * queue is the inbox) AND written to the structured log with the
 * request id — the tie-in to F12.13's error reporting. There is
 * no external ticketing system and none is claimed.
 */
final class SupportReportService
{
    /**
     * @param  array{title: string, description: string, page: string|null, severity: string}  $data
     */
    public function create(Business $business, User $reporter, array $data, ?string $requestId, ?string $userAgent): SupportReport
    {
        $report = SupportReport::query()->create([
            'business_id' => $business->getKey(),
            'user_id' => $reporter->getKey(),
            'request_id' => $requestId,
            'title' => $data['title'],
            'description' => $data['description'],
            'page' => $data['page'],
            'user_agent' => $userAgent,
            'app_version' => app()->version(),
            'severity' => $data['severity'],
            'status' => SupportReport::STATUS_OPEN,
        ]);

        AuditLogger::record('support.report_created', $report, [
            'title' => $data['title'],
            'severity' => $data['severity'],
        ], $reporter, (int) $business->getKey());

        // The platform owner hears about it in his inbox: a report that
        // only lives inside one shop's screen is a report nobody answers.
        $shopName = (string) $business->name;
        $reporterName = (string) $reporter->name;
        $reporterEmail = (string) $reporter->email;
        dispatch(function () use ($shopName, $reporterName, $reporterEmail, $data): void {
            try {
                \Illuminate\Support\Facades\Mail::to('DukkanOS2027@gmail.com')
                    ->send(new \App\Mail\SupportReportMail($shopName, [
                        'المحل' => $shopName,
                        'مقدّم البلاغ' => $reporterName.' ('.$reporterEmail.')',
                        'العنوان' => (string) $data['title'],
                        'الصفحة' => (string) ($data['page'] ?? '—'),
                        'الخطورة' => (string) $data['severity'],
                        'التفاصيل' => (string) $data['description'],
                    ]));
            } catch (\Throwable $e) {
                Log::error('support report mail failed', ['error' => $e->getMessage()]);
            }
        })->afterResponse();

        Log::info('support_report_created', [
            'report_id' => $report->getKey(),
            'business_id' => (int) $business->getKey(),
            'severity' => $data['severity'],
            'request_id' => $requestId,
        ]);

        return $report;
    }

    public function changeStatus(SupportReport $report, string $status, User $actor): SupportReport
    {
        $previous = $report->status;

        $report->update([
            'status' => $status,
            'resolved_by' => in_array($status, [SupportReport::STATUS_RESOLVED, SupportReport::STATUS_CLOSED], true)
                ? $actor->getKey()
                : null,
            'resolved_at' => in_array($status, [SupportReport::STATUS_RESOLVED, SupportReport::STATUS_CLOSED], true)
                ? CarbonImmutable::now()
                : null,
        ]);

        AuditLogger::record('support.report_status_changed', $report, [
            'from' => $previous,
            'to' => $status,
        ], $actor, (int) $report->business_id);

        return $report->fresh();
    }
}
