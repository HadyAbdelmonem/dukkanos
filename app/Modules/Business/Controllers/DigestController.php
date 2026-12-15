<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Actions\SendDigestAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Models\DigestDelivery;
use App\Modules\Business\Models\DigestRecipient;
use App\Modules\Business\Requests\StoreDigestRecipientRequest;
use App\Modules\Business\Requests\UpdateDigestRecipientRequest;
use App\Modules\Business\Services\DigestBuilder;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Business\Support\DuplicateDigestException;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Owner digest (F10.7, E10.8): delivery history, detail
 * (frozen payload + WhatsApp share-ready text), recipient
 * schedules, and manual send-now. The digest itself is
 * built by DigestBuilder with the recipient as viewer,
 * so profit and per-account balances are gated exactly
 * as on the dashboard; this controller only guards the
 * doors (`digest.view` / `digest.manage`).
 */
final class DigestController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly DigestBuilder $builder,
        private readonly SendDigestAction $send,
    ) {}

    public function index(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        $page = DigestDelivery::query()
            ->where('business_id', $businessModel->getKey())
            ->with('user')
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        $deliveries = $page->getCollection()->map(
            fn (DigestDelivery $delivery): array => $this->presentDelivery($delivery),
        )->all();

        $recipients = DigestRecipient::query()
            ->where('business_id', $businessModel->getKey())
            ->with('user')
            ->orderBy('id')
            ->get()
            ->map(fn (DigestRecipient $recipient): array => $this->presentRecipient($recipient))
            ->all();

        $members = BusinessMember::query()
            ->where('business_id', $businessModel->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->with('user')
            ->orderBy('id')
            ->get()
            ->map(fn (BusinessMember $member): array => [
                'id' => (int) $member->user_id,
                'name' => (string) $member->user->name,
                'email' => (string) $member->user->email,
                'can_receive' => $this->permissions->userCan($member->user, $businessModel, 'digest.view'),
            ])
            ->all();

        return Inertia::render('Business/Digests/Index', [
            'business' => $businessModel->only(['id', 'name']),
            'deliveries' => $deliveries,
            'recipients' => $recipients,
            'members' => $members,
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'per_page' => $page->perPage(),
            ],
        ]);
    }

    public function show(int $business, int $delivery): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeView($businessModel);

        $deliveryModel = DigestDelivery::query()
            ->where('business_id', $businessModel->getKey())
            ->with('user')
            ->findOrFail($delivery);

        return Inertia::render('Business/Digests/Show', [
            'business' => $businessModel->only(['id', 'name']),
            'delivery' => array_merge($this->presentDelivery($deliveryModel), [
                'payload' => $deliveryModel->payload,
                'whatsapp_text' => $deliveryModel->whatsapp_text,
                'whatsapp_url' => 'https://wa.me/?text='.urlencode($deliveryModel->whatsapp_text),
            ]),
        ]);
    }

    public function sendNow(int $business, Request $request): JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);
        $this->authorizeView($businessModel);

        // A sandbox business has no owner digest to send (F12.7, E12.6).
        if ((bool) $businessModel->is_sandbox) {
            return response()->json(['message' => trans('digest.sandbox_refused')], 422);
        }

        $validated = $request->validate([
            'frequency' => ['sometimes', 'string', 'in:'.implode(',', DigestRecipient::FREQUENCIES)],
        ]);

        $frequency = (string) ($validated['frequency'] ?? DigestRecipient::FREQUENCY_DAILY);
        $now = CarbonImmutable::now($businessModel->timezone ?: 'Africa/Cairo');
        $period = $this->builder->periodFor($frequency, $now);

        try {
            $delivery = ($this->send)($businessModel, $this->user(), $period['from'], $period['to'], $frequency);
        } catch (DuplicateDigestException) {
            return response()->json(['message' => trans('digest.already_sent')], 422);
        }

        AuditLogger::record('digest.sent', $delivery, [
            'frequency' => $frequency,
            'period_from' => $period['from'],
            'period_to' => $period['to'],
        ], $this->user(), (int) $businessModel->getKey());

        return response()->json(['delivery' => $this->presentDelivery($delivery)], 201);
    }

    public function storeRecipient(int $business, StoreDigestRecipientRequest $request): JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        $validated = $request->validated();

        $recipient = DigestRecipient::create([
            'business_id' => $businessModel->getKey(),
            'user_id' => $validated['user_id'],
            'frequency' => $validated['frequency'],
            'weekday' => $validated['weekday'] ?? null,
            'time' => $validated['time'],
            'enabled' => $validated['enabled'] ?? true,
        ]);

        AuditLogger::record('digest.recipient.created', $recipient, [
            'user_id' => $recipient->user_id,
            'frequency' => $recipient->frequency,
        ], $this->user(), (int) $businessModel->getKey());

        return response()->json(['recipient' => $this->presentRecipient($recipient)], 201);
    }

    public function updateRecipient(int $business, int $recipient, UpdateDigestRecipientRequest $request): JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        $recipientModel = DigestRecipient::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($recipient);

        $validated = $request->validated();

        $frequency = (string) ($validated['frequency'] ?? $recipientModel->frequency);
        $weekday = $validated['weekday'] ?? $recipientModel->weekday;

        if ($frequency === DigestRecipient::FREQUENCY_WEEKLY && $weekday === null) {
            return response()->json(['message' => trans('validation.required', ['attribute' => trans('digest.weekday')])], 422);
        }

        if ($frequency === DigestRecipient::FREQUENCY_DAILY) {
            $weekday = null;
        }

        $recipientModel->update([
            'frequency' => $frequency,
            'weekday' => $weekday,
            'time' => $validated['time'] ?? $recipientModel->time,
            'enabled' => $validated['enabled'] ?? $recipientModel->enabled,
        ]);

        AuditLogger::record('digest.recipient.updated', $recipientModel, [
            'frequency' => $recipientModel->frequency,
            'enabled' => $recipientModel->enabled,
        ], $this->user(), (int) $businessModel->getKey());

        return response()->json(['recipient' => $this->presentRecipient($recipientModel)]);
    }

    public function destroyRecipient(int $business, int $recipient): JsonResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeManage($businessModel);

        $recipientModel = DigestRecipient::query()
            ->where('business_id', $businessModel->getKey())
            ->findOrFail($recipient);

        $recipientModel->delete();

        AuditLogger::record('digest.recipient.deleted', $recipientModel, [
            'user_id' => $recipientModel->user_id,
        ], $this->user(), (int) $businessModel->getKey());

        return response()->json([], 204);
    }

    private function authorizeView(Business $business): void
    {
        abort_unless(
            $this->permissions->userCan($this->user(), $business, 'digest.view'),
            403,
        );
    }

    private function authorizeManage(Business $business): void
    {
        abort_unless(
            $this->permissions->userCan($this->user(), $business, 'digest.manage'),
            403,
        );
    }

    /** @return array<string, mixed> */
    private function presentDelivery(DigestDelivery $delivery): array
    {
        return [
            'id' => (int) $delivery->getKey(),
            'user' => $delivery->user !== null ? [
                'id' => (int) $delivery->user->getKey(),
                'name' => (string) $delivery->user->name,
                'email' => (string) $delivery->user->email,
            ] : null,
            'frequency' => (string) $delivery->frequency,
            'period_from' => (string) $delivery->period_from,
            'period_to' => (string) $delivery->period_to,
            'channel' => (string) $delivery->channel,
            'status' => (string) $delivery->status,
            'sent_at' => $delivery->sent_at !== null ? (string) $delivery->sent_at : null,
            'error' => $delivery->error !== null ? (string) $delivery->error : null,
            'subject' => (string) $delivery->subject,
        ];
    }

    /** @return array<string, mixed> */
    private function presentRecipient(DigestRecipient $recipient): array
    {
        return [
            'id' => (int) $recipient->getKey(),
            'user' => $recipient->user !== null ? [
                'id' => (int) $recipient->user->getKey(),
                'name' => (string) $recipient->user->name,
                'email' => (string) $recipient->user->email,
            ] : null,
            'frequency' => (string) $recipient->frequency,
            'weekday' => $recipient->weekday,
            'time' => (string) $recipient->time,
            'enabled' => (bool) $recipient->enabled,
        ];
    }
}
