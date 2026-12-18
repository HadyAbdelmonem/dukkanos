<?php

declare(strict_types=1);

namespace App\Modules\Platform\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\SupportReport;
use App\Shared\Audit\AuditLogger;
use App\Shared\Tenancy\TenantScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Support reports from every shop, in one queue. The console reads and
 * answers them; the answer is visible to the shop that filed the report.
 * Every change is audited like the other console actions.
 */
final class PlatformSupportController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('platform');

        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));

        $reports = SupportReport::query()
            ->withoutGlobalScope(TenantScope::class)
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('title', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhere('page', 'like', "%{$search}%")
                ->orWhereIn('business_id', Business::query()
                    ->withoutGlobalScope(TenantScope::class)
                    ->where('name', 'like', "%{$search}%")
                    ->select('id'))
                ->orWhereHas('reporter', fn ($u) => $u->where('name', 'like', "%{$search}%"))))
            ->leftJoin('businesses', 'businesses.id', '=', 'support_reports.business_id')
            ->select('support_reports.*', 'businesses.name as shop_name')
            ->with('reporter')
            ->orderBy('created_at', 'desc')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (SupportReport $report): array => [
                'id' => $report->getKey(),
                'shop' => $report->shop_name ?? null,
                'reporter' => $report->reporter?->name,
                'reporter_email' => $report->reporter?->email,
                'title' => $report->title,
                'description' => $report->description,
                'page' => $report->page,
                'severity' => $report->severity,
                'status' => $report->status,
                'answer' => $report->answer,
                'answered_at' => $report->answered_at,
                'created_at' => $report->created_at?->toIso8601String(),
            ])
            ->toArray();

        return Inertia::render('Platform/Support/Index', [
            'reports' => $reports,
            'filters' => ['search' => $search, 'status' => $status],
            'statuses' => [
                SupportReport::STATUS_OPEN,
                'answered',
                SupportReport::STATUS_CLOSED,
            ],
        ]);
    }

    public function answer(Request $request, int $report): RedirectResponse
    {
        Gate::authorize('platform');

        $data = $request->validate([
            'answer' => ['required', 'string', 'max:5000'],
            'status' => ['required', 'string', 'in:open,answered,closed'],
        ]);

        $model = SupportReport::query()
            ->withoutGlobalScope(TenantScope::class)
            ->findOrFail($report);

        $previous = $model->status;

        $model->forceFill([
            'answer' => (string) $data['answer'],
            'status' => (string) $data['status'],
            'answered_by' => $request->user()?->getKey(),
            'answered_at' => now(),
        ])->save();

        AuditLogger::record('platform.support_answered', $model, [
            'status' => ['old' => $previous, 'new' => (string) $data['status']],
            'answer' => ['old' => null, 'new' => mb_substr((string) $data['answer'], 0, 120)],
        ], $request->user(), (int) $model->business_id);

        return back()->with('success', 'تم حفظ الرد');
    }
}
