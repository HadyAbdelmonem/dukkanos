<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Models\Alert;
use App\Modules\Business\Models\AlertRecipient;
use App\Modules\Business\Models\AlertRule;
use App\Modules\Business\Models\AlertSubscription;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Requests\UpdateAlertRuleRequest;
use App\Modules\Business\Services\AlertEvaluationService;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Support\AlertRuleRegistry;
use App\Shared\Audit\AuditLogger;
use App\Shared\Dates\DisplayDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Alert center (F10.5, E10.6): the in-app list of open
 * conditions, read/unread per user, grouping by rule, rule
 * management, per-user subscriptions, and manual
 * evaluation. The center only ever lists alerts the viewer
 * has a recipient row for AND still holds the rule's
 * permission for — recipient rows alone never grant
 * visibility (D4/D5).
 */
final class AlertController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly AlertEvaluationService $evaluation,
    ) {}

    public function index(int $business, Request $request): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        $me = $this->user();

        // Visibility is decided in the QUERY, not after
        // pagination: the viewer only ever sees rules they
        // still hold the permission for (D5). Filtering after
        // paginate() would silently shrink pages.
        $visibleKeys = collect(AlertRuleRegistry::definitions())
            ->filter(fn (array $definition): bool => $this->permissions->userCan($me, $businessModel, $definition['permission']))
            ->map(fn (array $definition): string => $definition['key'])
            ->all();

        $query = Alert::query()
            ->where('alerts.business_id', $businessModel->getKey())
            ->whereIn('alerts.rule_key', $visibleKeys)
            ->notUnsubscribed((int) $businessModel->getKey(), (int) $me->getKey())
            ->join('alert_recipients', 'alert_recipients.alert_id', '=', 'alerts.id')
            ->where('alert_recipients.user_id', $me->getKey())
            ->select('alerts.*', 'alert_recipients.read_at as recipient_read_at');

        $ruleKey = $request->query('rule_key');
        if (is_string($ruleKey) && $ruleKey !== '') {
            $query->where('alerts.rule_key', $ruleKey);
        }

        $status = $request->query('status');
        if ($status === Alert::STATUS_OPEN || $status === Alert::STATUS_RESOLVED) {
            $query->where('alerts.status', $status);
        }

        if ($request->query('unread') === '1') {
            $query->whereNull('alert_recipients.read_at');
        }

        $page = $query->orderByDesc('alerts.created_at')->paginate(25)->withQueryString();

        $visible = $page->getCollection()->map(
            fn (Alert $alert): array => $this->present($alert),
        )->all();

        $grouped = null;
        if ($request->query('group') === 'rule') {
            $grouped = collect($visible)->groupBy('rule_key')->map(
                fn ($group): array => [
                    'rule_key' => (string) $group->first()['rule_key'],
                    'count' => $group->count(),
                    'alerts' => $group->values()->all(),
                ],
            )->values()->all();
        }

        return Inertia::render('Business/Alerts/Index', [
            'business' => $businessModel->only(['id', 'name']),
            'alerts' => $visible,
            'groups' => $grouped,
            'unreadCount' => $this->unreadCount($businessModel),
            'canEvaluate' => $this->permissions->userCan($this->user(), $businessModel, 'alerts.manage'),
            'rules' => AlertRuleRegistry::definitions(),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'per_page' => $page->perPage(),
            ],
            'filters' => [
                'rule_key' => $ruleKey,
                'status' => $status,
                'unread' => $request->query('unread') === '1',
                'group' => $request->query('group'),
            ],
        ]);
    }

    public function read(int $business, int $alert): JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        $recipient = AlertRecipient::query()
            ->whereHas('alert', fn ($query) => $query->where('business_id', $businessModel->getKey()))
            ->where('alert_id', $alert)
            ->where('user_id', $this->user()->getKey())
            ->first();

        abort_if($recipient === null, 404);

        $recipient->update(['read_at' => CarbonImmutable::now()]);

        return response()->json(['alert_id' => $alert, 'read_at' => $recipient->read_at]);
    }

    public function readAll(int $business): JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        $now = CarbonImmutable::now();

        $count = AlertRecipient::query()
            ->whereHas('alert', fn ($query) => $query
                ->where('business_id', $businessModel->getKey())
                ->where('status', Alert::STATUS_OPEN))
            ->where('user_id', $this->user()->getKey())
            ->whereNull('read_at')
            ->update(['read_at' => $now]);

        return response()->json(['marked' => $count]);
    }

    public function rules(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        return Inertia::render('Business/Alerts/Rules', [
            'business' => $businessModel->only(['id', 'name']),
            'rules' => $this->presentRules($businessModel),
            'canManage' => $this->permissions->userCan($this->user(), $businessModel, 'alerts.manage'),
        ]);
    }

    public function updateRule(int $business, string $ruleKey, UpdateAlertRuleRequest $request): JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        abort_unless($this->permissions->userCan($this->user(), $businessModel, 'alerts.manage'), 403);

        $definition = AlertRuleRegistry::definition($ruleKey);
        abort_if($definition === null, 404);

        /** @var array{enabled?: bool, thresholds?: array<string, int>} $validated */
        $validated = $request->validated();

        $rule = AlertRule::query()->firstOrCreate(
            ['business_id' => $businessModel->getKey(), 'key' => $ruleKey],
            ['enabled' => true, 'thresholds' => $definition['thresholds']],
        );

        $before = ['enabled' => $rule->enabled, 'thresholds' => $rule->thresholds];

        $rule->update([
            'enabled' => $validated['enabled'] ?? $rule->enabled,
            'thresholds' => $validated['thresholds'] ?? $rule->thresholds,
        ]);

        AuditLogger::record('alert.rule.updated', $rule, [
            'before' => $before,
            'after' => ['enabled' => $rule->enabled, 'thresholds' => $rule->thresholds],
        ], $this->user(), (int) $businessModel->getKey());

        return response()->json(['rule' => $this->presentRule($businessModel, $ruleKey)]);
    }

    public function evaluate(int $business): JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        abort_unless($this->permissions->userCan($this->user(), $businessModel, 'alerts.manage'), 403);

        return response()->json($this->evaluation->evaluate($businessModel));
    }

    public function toggleSubscription(int $business, string $ruleKey, Request $request): JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        $definition = AlertRuleRegistry::definition($ruleKey);
        abort_if($definition === null, 404);

        $enabled = $request->boolean('enabled', true);

        AlertSubscription::query()->updateOrCreate(
            [
                'business_id' => $businessModel->getKey(),
                'user_id' => $this->user()->getKey(),
                'rule_key' => $ruleKey,
            ],
            ['enabled' => $enabled],
        );

        return response()->json(['rule_key' => $ruleKey, 'enabled' => $enabled]);
    }

    /** @return array<string, mixed> */
    private function present(Alert $alert): array
    {
        return [
            'id' => $alert->getKey(),
            'rule_key' => $alert->rule_key,
            'severity' => $alert->severity,
            'title' => trans($alert->title_key, DisplayDate::params($alert->title_params ?? [])),
            'status' => $alert->status,
            'url' => $alert->url,
            'meta' => $alert->meta ?? [],
            'read_at' => $alert->recipient_read_at ?? null,
            'created_at' => $alert->created_at,
            'resolved_at' => $alert->resolved_at,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function presentRules(Business $business): array
    {
        $rules = AlertRule::query()
            ->where('business_id', $business->getKey())
            ->get()
            ->keyBy('key');

        $out = [];

        foreach (AlertRuleRegistry::definitions() as $definition) {
            $out[] = $this->presentRule($business, $definition['key'], $rules->get($definition['key']));
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function presentRule(Business $business, string $key, ?AlertRule $rule = null): array
    {
        $definition = AlertRuleRegistry::definition($key);
        $rule ??= AlertRule::query()
            ->where('business_id', $business->getKey())
            ->where('key', $key)
            ->first();

        $openCount = Alert::query()
            ->where('business_id', $business->getKey())
            ->where('rule_key', $key)
            ->where('status', Alert::STATUS_OPEN)
            ->count();

        return [
            'key' => $key,
            'name' => trans('alerts.rules.'.$key),
            'severity' => $definition['severity'],
            'permission' => $definition['permission'],
            'available' => $definition['available'],
            'unavailable_reason' => $definition['unavailable_reason'],
            'enabled' => $rule !== null ? $rule->enabled : true,
            'thresholds' => $rule !== null ? $rule->thresholds : $definition['thresholds'],
            'default_thresholds' => $definition['thresholds'],
            'open_count' => $openCount,
        ];
    }

    private function authorizeView(Business $business): void
    {
        abort_unless($this->permissions->userCan($this->user(), $business, 'alerts.view'), 403);
    }

    private function unreadCount(Business $business): int
    {
        return AlertRecipient::query()
            ->whereHas('alert', fn ($query) => $query
                ->where('business_id', $business->getKey())
                ->where('status', Alert::STATUS_OPEN)
                ->notUnsubscribed((int) $business->getKey(), (int) $this->user()->getKey()))
            ->where('user_id', $this->user()->getKey())
            ->whereNull('read_at')
            ->count();
    }
}
