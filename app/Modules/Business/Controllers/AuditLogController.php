<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;


use Illuminate\Support\Facades\Lang;
use App\Models\AuditLog;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Requests\AuditFilterRequest;
use App\Modules\Business\Support\AuditDiff;
use App\Modules\Identity\Models\User;
use App\Shared\Attribution\AttributionPresenter;
use App\Shared\Dates\DisplayDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Audit-log viewer (F2.6, E2.8). Read-only: list with filters +
 * server pagination, and a detail page with the before/after
 * diff. The log is scoped to the context business twice over —
 * the TenantScope (F2.5) and the explicit `business_id` where —
 * so a foreign audit id 404s. Filter option lists are built
 * from THIS business's log only, so a filter can never select
 * another business's users, actions, or entities.
 */
final class AuditLogController
{
    use ResolvesBusiness;

    /** Hard cap on exported rows (Settings/rest Batch C). */
    public const EXPORT_CAP = 5000;

    public function index(int $business, AuditFilterRequest $request): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [AuditLog::class, $business]);

        $validated = $request->validated();
        $tz = $business->timezone;

        $logs = $this->filteredQuery($business, $validated)->paginate(15)->withQueryString();

        $logs->getCollection()->transform(fn (AuditLog $log) => $this->rowData($log, $tz));

        return Inertia::render('Business/Audit/Index', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'logs' => $logs,
            'filters' => [
                'user_id' => $validated['user_id'] ?? null,
                'action' => $validated['action'] ?? null,
                'auditable_type' => $validated['auditable_type'] ?? null,
                'date_from' => $validated['date_from'] ?? null,
                'date_to' => $validated['date_to'] ?? null,
            ],
            'users' => $this->userOptions($business),
            'actions' => $this->actionOptions($business),
            'entityTypes' => $this->entityTypeOptions($business),
            'timezone' => $tz,
        ]);
    }

    /**
     * CSV export of the filtered log (Settings/rest Batch C).
     * Same permission as viewing (`audit.view` via viewAny), same
     * filters, capped at EXPORT_CAP newest rows. Metadata only —
     * the before/after `changes` payload is never bulk-exported.
     */
    public function export(int $business, AuditFilterRequest $request): StreamedResponse
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [AuditLog::class, $business]);

        $tz = $business->timezone;
        $rows = $this->filteredQuery($business, $request->validated())
            ->limit(self::EXPORT_CAP)
            ->get();

        return response()->streamDownload(function () use ($rows, $tz): void {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM so Excel renders the Arabic labels.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['id', 'created_at', 'actor_name', 'actor_email', 'action', 'action_label', 'entity_type', 'entity_id', 'ip_address']);

            foreach ($rows as $log) {
                $row = $this->rowData($log, $tz);
                fputcsv($out, array_map(
                    fn (?string $cell): string => $this->csvCell($cell),
                    [
                        (string) $row['id'],
                        DisplayDate::dateTime($row['created_at']) ?? '',
                        $row['actor']['name'] ?? '',
                        $row['actor']['email'] ?? '',
                        $row['action'],
                        $row['action_label'],
                        $row['entity_type'] ?? '',
                        $row['entity_id'] === null ? '' : (string) $row['entity_id'],
                        $log->ip_address ?? '',
                    ],
                ));
            }

            fclose($out);
        }, 'audit-log.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The shared filtered query behind the list and the export.
     *
     * @param  array<string, mixed>  $validated
     * @return Builder<AuditLog>
     */
    private function filteredQuery(Business $business, array $validated): Builder
    {
        $tz = $business->timezone;

        $query = AuditLog::query()
            ->where('business_id', $business->getKey())
            ->with('user:id,name,email')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (! empty($validated['user_id'])) {
            $query->where('user_id', $validated['user_id']);
        }

        if (! empty($validated['action'])) {
            $query->where('action', $validated['action']);
        }

        if (! empty($validated['auditable_type'])) {
            $query->where('auditable_type', $validated['auditable_type']);
        }

        if (! empty($validated['date_from'])) {
            $query->where('created_at', '>=', Carbon::parse($validated['date_from'], $tz)->startOfDay()->utc());
        }

        if (! empty($validated['date_to'])) {
            $query->where('created_at', '<=', Carbon::parse($validated['date_to'], $tz)->endOfDay()->utc());
        }

        return $query;
    }

    /** Neutralise spreadsheet formula injection in exported cells. */
    private function csvCell(?string $cell): string
    {
        $cell = $cell ?? '';

        return $cell !== '' && str_contains("=+-@\t\r", $cell[0]) ? "'".$cell : $cell;
    }

    public function show(int $business, int $auditLog): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('viewAny', [AuditLog::class, $business]);

        /** @var AuditLog $log */
        $log = AuditLog::query()
            ->where('business_id', $business->getKey())
            ->with('user:id,name,email')
            ->findOrFail($auditLog);

        $tz = $business->timezone;

        return Inertia::render('Business/Audit/Show', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'documentAttribution' => $this->documentAttribution($business, $log),
            'documentTimeline' => $this->documentTimeline($business, $log, $tz),
            'log' => array_merge($this->rowData($log, $tz), [
                'ip_address' => $log->ip_address,
                'user_agent' => $log->user_agent,
                'diff' => AuditDiff::rows($log->changes),
            ]),
            'timezone' => $tz,
        ]);
    }

    /**
     * Phase 20 (F20.5): the document view inside the activity log —
     * the same attribution block the document screen shows, read
     * from the same row through the same presenter, so the two can
     * never disagree. Only whitelisted document types, only inside
     * this business; anything else yields an empty block.
     *
     * @return list<array<string, mixed>>
     */
    private function documentAttribution(Business $business, AuditLog $log): array
    {
        $document = $this->auditedDocument($business, $log);

        return $document === null ? [] : AttributionPresenter::for($document, $business);
    }

    /**
     * Who did what to this document, oldest first (F20.5).
     *
     * @return list<array<string, mixed>>
     */
    private function documentTimeline(Business $business, AuditLog $log, string $tz): array
    {
        if ($log->auditable_type === null || $log->auditable_id === null
            || $this->auditedDocument($business, $log) === null) {
            return [];
        }

        return AuditLog::query()
            ->where('business_id', $business->getKey())
            ->where('auditable_type', $log->auditable_type)
            ->where('auditable_id', $log->auditable_id)
            ->with('user:id,name,email')
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(100)
            ->get()
            ->map(fn (AuditLog $entry): array => $this->rowData($entry, $tz))
            ->all();
    }

    private function auditedDocument(Business $business, AuditLog $log): ?Model
    {
        $whitelist = [
            'App\\Modules\\Sales\\Models\\SalesInvoice',
            'App\\Modules\\Purchasing\\Models\\PurchaseInvoice',
            'App\\Modules\\Sales\\Models\\Quotation',
            'App\\Modules\\Sales\\Models\\SalesOrder',
            'App\\Modules\\Sales\\Models\\SalesReturn',
            'App\\Modules\\Purchasing\\Models\\PurchaseReturn',
            'App\\Modules\\Payments\\Models\\Payment',
            'App\\Modules\\Business\\Models\\Expense',
            'App\\Modules\\Inventory\\Models\\StockAdjustment',
            'App\\Modules\\Accounting\\Models\\JournalEntry',
            'App\\Modules\\Business\\Models\\CashAccountMovement',
            'App\\Modules\\Payments\\Models\\InternalTransfer',
            'App\\Modules\\Purchasing\\Models\\PurchaseOrder',
            'App\\Modules\\Purchasing\\Models\\PurchaseReceipt',
            'App\\Modules\\Consignment\\Models\\ConsignmentReceipt',
            'App\\Modules\\Consignment\\Models\\ConsignmentReturn',
            'App\\Modules\\LandedCost\\Models\\LandedCostDocument',
            'App\\Modules\\Business\\Models\\OwnerTransaction',
            'App\\Modules\\Inventory\\Models\\StockTransfer',
            'App\\Modules\\Inventory\\Models\\StockMovement',
        ];

        if ($log->auditable_type === null || $log->auditable_id === null
            || ! in_array($log->auditable_type, $whitelist, true)) {
            return null;
        }

        $class = $log->auditable_type;

        /** @var Model|null */
        return $class::query()
            ->where('business_id', $business->getKey())
            ->find($log->auditable_id);
    }

    /**
     * @return array<string, mixed>
     */
    private function rowData(AuditLog $log, string $tz): array
    {
        $action = $log->action;

        return [
            'id' => $log->getKey(),
            'action' => $action,
            'action_label' => $this->actionLabel($action),
            'actor' => $log->user !== null
                ? ['id' => $log->user->getKey(), 'name' => $log->user->name, 'email' => $log->user->email]
                : ($log->user_id !== null
                    ? ['id' => (int) $log->user_id, 'name' => $this->retiredActorLabel((int) $log->user_id), 'email' => '']
                    : null),
            'entity_type' => $log->auditable_type !== null ? class_basename($log->auditable_type) : null,
            'entity_label' => $log->auditable_type !== null ? $this->entityLabel($log->auditable_type) : null,
            'entity_id' => $log->auditable_id,
            'created_at' => $log->created_at->setTimezone($tz)->format('Y-m-d H:i'),
        ];
    }

    /**
     * The temporary accounts used for review are deleted afterwards, so an
     * audit row keeps a user id with no user behind it. The history is never
     * rewritten: the row keeps its stored actor id, and only the display
     * label says what that id was (a retired test account, or any other
     * account that no longer exists).
     */
    private function retiredActorLabel(int $userId): string
    {
        // The app has no way to delete a real account, so an audit row whose
        // actor is gone is a review account that was removed after testing.
        return trans('audit.retired_test_actor', ['id' => $userId]);
    }

    /**
     * @return array<int, array{id: int, name: string, email: string}>
     */
    private function userOptions(Business $business): array
    {
        $ids = AuditLog::query()
            ->where('business_id', $business->getKey())
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id');

        return User::query()
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn (User $user) => ['id' => $user->getKey(), 'name' => $user->name, 'email' => $user->email])
            ->all();
    }

    /**
     * The Arabic name of an audit event. The map is read as a flat
     * array on purpose: the keys contain dots ("sales.invoice_posted"),
     * and trans('audit.actions.sales.invoice_posted') would look for a
     * nested array and fall back to the raw key.
     */
    private function actionLabel(string $action): string
    {
        /** @var array<string, string> $map */
        $map = (array) Lang::get('audit.actions');

        return $map[$action] ?? str_replace(['.', '_'], ' ', $action);
    }

    /**
     * Action filter options: the stored action (what the filter
     * queries on) plus its translated label (what the user sees).
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function actionOptions(Business $business): array
    {
        return AuditLog::query()
            ->where('business_id', $business->getKey())
            ->whereNotNull('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->map(fn (string $action): array => [
                'value' => $action,
                'label' => $this->actionLabel($action),
            ])
            ->values()
            ->all();
    }

    /**
     * The translated name of an audited entity type. The stored
     * value is the morph class; the user sees its Arabic label
     * (audit.entities), never the raw class name. Unknown types
     * fall back to a humanised class name, not the raw string.
     */
    private function entityLabel(string $auditableType): string
    {
        $base = class_basename($auditableType);

        /** @var array<string, string> $map */
        $map = (array) Lang::get('audit.entities');

        return $map[$base] ?? trim((string) preg_replace('/(?<!^)([A-Z])/', ' $1', $base));
    }

    /**
     * Entity-type filter options: the stored value is the full
     * morph class (what the filter queries on); the label is the
     * translated entity name (what the user sees).
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function entityTypeOptions(Business $business): array
    {
        return AuditLog::query()
            ->where('business_id', $business->getKey())
            ->whereNotNull('auditable_type')
            ->distinct()
            ->orderBy('auditable_type')
            ->pluck('auditable_type')
            ->map(fn ($value) => ['value' => (string) $value, 'label' => $this->entityLabel((string) $value)])
            ->values()
            ->all();
    }
}
