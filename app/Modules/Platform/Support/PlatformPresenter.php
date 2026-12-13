<?php

declare(strict_types=1);

namespace App\Modules\Platform\Support;

use App\Models\AuditLog;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\User;
use App\Shared\Mail\MailDelivery;
use App\Shared\Mail\MailLog;
use App\Shared\Tenancy\TenantScope;
use Illuminate\Support\Facades\DB;

/**
 * Metadata-only presenters for the platform console
 * (Phase 17, F17.3/F17.6/F17.7, P17-ADR-02).
 *
 * Whitelisted fields only: names, status, counts, activity.
 * No financial documents, balances, customer data, password
 * hashes, two-factor secrets, recovery codes or tokens ever
 * leave through here — the arrays are built field by field,
 * never by serialising a model.
 */
final class PlatformPresenter
{
    /**
     * @param  iterable<int, Business>  $businesses
     * @return array<int, array<string, mixed>>
     */
    public static function shops(iterable $businesses): array
    {
        $ids = [];
        foreach ($businesses as $business) {
            $ids[] = (int) $business->getKey();
        }

        $owners = self::ownersFor($ids);
        $memberCounts = self::memberCountsFor($ids);
        $lastActivity = self::lastActivityForBusinesses($ids);

        $rows = [];
        foreach ($businesses as $business) {
            $id = (int) $business->getKey();
            $owner = $owners[$id] ?? null;

            $rows[] = [
                'id' => $id,
                'name' => $business->name,
                'subdomain' => $business->subdomain,
                'shop_address' => ShopAddress::pathFor($business),
                'status' => $business->status,
                'activity_preset' => $business->activity_preset,
                'is_sandbox' => (bool) $business->is_sandbox,
                'owner_name' => $owner['name'] ?? null,
                'owner_email' => $owner['email'] ?? null,
                'member_count' => $memberCounts[$id] ?? 0,
                'created_at' => $business->created_at?->toIso8601String(),
                'suspended_at' => $business->suspended_at?->toIso8601String(),
                'suspended_reason' => $business->suspended_reason,
                'last_activity_at' => isset($lastActivity[$id])
                    ? date('c', $lastActivity[$id])
                    : null,
            ];
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    public static function shop(Business $business): array
    {
        return self::shops([$business])[0];
    }

    /**
     * Members of one shop with roles and last activity (F17.3).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function members(Business $business): array
    {
        $members = BusinessMember::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('business_id', $business->getKey())
            ->with(['user:id,name,email,email_verified_at,is_platform_owner', 'roles'])
            ->orderBy('id')
            ->get();

        $lastActivity = self::lastActivityForUsers(
            $members->map(fn (BusinessMember $m): int => (int) $m->user_id)->all(),
        );

        return $members->map(function (BusinessMember $member) use ($lastActivity): array {
            $user = $member->user;

            return [
                'id' => (int) $member->getKey(),
                'user_id' => (int) $member->user_id,
                'name' => $user?->name,
                'email' => $user?->email,
                'status' => $member->status,
                'roles' => $member->roles->map(fn ($role): array => [
                    'name' => $role->name,
                    'template' => $role->template,
                ])->values()->all(),
                'joined_at' => $member->joined_at?->toIso8601String(),
                'last_activity_at' => isset($lastActivity[(int) $member->user_id])
                    ? date('c', $lastActivity[(int) $member->user_id])
                    : null,
            ];
        })->values()->all();
    }

    /**
     * Provisioning handoff checklist (Phase 19, F19.8): every
     * step reflects real rows — green only when the underlying
     * data exists — and links to the place that performs it.
     * Metadata only, like everything in the console.
     *
     * @return array<int, array{key: string, done: bool, detail: string|null, href: string|null}>
     */
    public static function setupChecklist(Business $business): array
    {
        $id = (int) $business->getKey();
        $address = ShopAddress::pathFor($business);
        $membersPath = ($address ?? '').'/businesses/'.$id.'/members';

        $owner = self::ownersFor([$id])[$id] ?? null;

        $activeMembers = BusinessMember::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('business_id', $id)
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->count();

        $pendingInvitations = BusinessInvitation::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('business_id', $id)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->whereNull('replaced_at')
            ->where('expires_at', '>', now())
            ->count();

        $branches = DB::table('branches')->where('business_id', $id)->count();
        $warehouses = DB::table('warehouses')->where('business_id', $id)->count();
        $cashAccounts = DB::table('cash_accounts')->where('business_id', $id)->count();
        $roles = DB::table('roles')->where('business_id', $id)->count();

        $mail = app(MailDelivery::class);

        return [
            [
                'key' => 'owner_account',
                'done' => $owner !== null,
                'detail' => $owner !== null
                    ? trim(($owner['name'] ?? '').' '.($owner['email'] ?? ''))
                    : null,
                'href' => null,
            ],
            [
                'key' => 'shop_address',
                'done' => $address !== null,
                'detail' => $address,
                'href' => $address,
            ],
            [
                'key' => 'foundation',
                'done' => $branches > 0 && $warehouses > 0 && $cashAccounts > 0,
                'detail' => null,
                'href' => $address !== null ? ShopAddress::dashboardPath($business) : null,
            ],
            [
                'key' => 'roles',
                'done' => $roles > 0,
                'detail' => (string) $roles,
                'href' => $membersPath,
            ],
            [
                'key' => 'team',
                'done' => $activeMembers > 1,
                'detail' => (string) $activeMembers,
                'href' => $membersPath,
            ],
            [
                'key' => 'invitations_pending',
                'done' => $pendingInvitations === 0,
                'detail' => (string) $pendingInvitations,
                'href' => $membersPath,
            ],
            [
                'key' => 'mail_transport',
                'done' => $mail->isDeliverable(),
                'detail' => $mail->transportLabel(),
                'href' => null,
            ],
        ];
    }

    /**
     * Pending invitations for the shop detail (F19.8): email,
     * role, expiry and the honest mail state. Never the token.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function pendingInvitations(Business $business): array
    {
        $invitations = BusinessInvitation::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('business_id', $business->getKey())
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->whereNull('replaced_at')
            ->with(['role:id,name,template', 'inviter:id,name'])
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $latestMail = MailLog::query()
            ->whereIn('business_invitation_id', $invitations->pluck('id'))
            ->orderByDesc('id')
            ->get()
            ->groupBy('business_invitation_id')
            ->map(fn ($rows) => $rows->first());

        return $invitations->map(fn (BusinessInvitation $invitation): array => [
            'id' => (int) $invitation->getKey(),
            'name' => $invitation->name,
            'email' => $invitation->email,
            'role_name' => $invitation->role?->name,
            'role_template' => $invitation->role?->template,
            'state' => $invitation->state(),
            'expires_at' => $invitation->expires_at->toIso8601String(),
            'invited_by' => $invitation->inviter?->name,
            'mail_status' => $latestMail->get($invitation->id)?->status,
        ])->values()->all();
    }

    /**
     * @param  iterable<int, User>  $users
     * @return array<int, array<string, mixed>>
     */
    public static function users(iterable $users): array
    {
        $ids = [];
        foreach ($users as $user) {
            $ids[] = (int) $user->getKey();
        }

        $memberships = BusinessMember::query()
            ->withoutGlobalScope(TenantScope::class)
            ->whereIn('user_id', $ids)
            ->with(['business:id,name,status', 'roles'])
            ->orderBy('id')
            ->get()
            ->groupBy('user_id');

        $lastActivity = self::lastActivityForUsers($ids);

        $rows = [];
        foreach ($users as $user) {
            $id = (int) $user->getKey();

            $rows[] = [
                'id' => $id,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'is_platform_owner' => $user->isPlatformOwner(),
                'created_at' => $user->created_at?->toIso8601String(),
                'last_activity_at' => isset($lastActivity[$id])
                    ? date('c', $lastActivity[$id])
                    : null,
                'businesses' => ($memberships[$id] ?? collect())
                    ->map(fn (BusinessMember $member): array => [
                        'id' => (int) $member->business_id,
                        'name' => $member->business?->name,
                        'status' => $member->business?->status,
                        'member_status' => $member->status,
                        'roles' => $member->roles->map(fn ($role): string => $role->name)->values()->all(),
                    ])->values()->all(),
            ];
        }

        return $rows;
    }

    /**
     * Audit rows for the cross-business feed (F17.7). The change
     * VALUES are not rendered (metadata only, P17-ADR-02) — only
     * which fields changed.
     *
     * @param  iterable<int, AuditLog>  $logs
     * @return array<int, array<string, mixed>>
     */
    public static function activity(iterable $logs): array
    {
        $businessIds = [];
        $userIds = [];
        foreach ($logs as $log) {
            if ($log->business_id !== null) {
                $businessIds[] = (int) $log->business_id;
            }
            if ($log->user_id !== null) {
                $userIds[] = (int) $log->user_id;
            }
        }

        $businessNames = Business::query()
            ->whereIn('id', array_unique($businessIds))
            ->pluck('name', 'id');
        $users = User::query()
            ->whereIn('id', array_unique($userIds))
            ->get(['id', 'name', 'email'])
            ->keyBy('id');

        $rows = [];
        foreach ($logs as $log) {
            $actor = $log->user_id !== null ? ($users[(int) $log->user_id] ?? null) : null;
            $changes = is_array($log->changes) ? $log->changes : [];

            $actionLabel = trans('audit.actions.'.$log->action);

            $rows[] = [
                'id' => (int) $log->getKey(),
                'action' => $log->action,
                'action_label' => $actionLabel === 'audit.actions.'.$log->action
                    ? $log->action
                    : $actionLabel,
                'actor_name' => $actor?->name,
                'actor_email' => $actor?->email,
                'business_id' => $log->business_id !== null ? (int) $log->business_id : null,
                'business_name' => $log->business_id !== null
                    ? ($businessNames[(int) $log->business_id] ?? null)
                    : null,
                'auditable_type' => $log->auditable_type !== null
                    ? class_basename($log->auditable_type)
                    : null,
                'auditable_id' => $log->auditable_id !== null ? (int) $log->auditable_id : null,
                'changed_fields' => array_keys($changes),
                'created_at' => $log->created_at?->toIso8601String(),
            ];
        }

        return $rows;
    }

    /**
     * The shop owner for display: the stamped `provisioned_owner_id`
     * when present, otherwise the earliest active Owner-template
     * member (grandfathered legacy shops).
     *
     * @param  array<int, int>  $businessIds
     * @return array<int, array{name: string|null, email: string|null}>
     */
    private static function ownersFor(array $businessIds): array
    {
        if ($businessIds === []) {
            return [];
        }

        $owners = [];

        $stamped = DB::table('businesses')
            ->join('users', 'users.id', '=', 'businesses.provisioned_owner_id')
            ->whereIn('businesses.id', $businessIds)
            ->get(['businesses.id as business_id', 'users.name', 'users.email']);

        foreach ($stamped as $row) {
            $owners[(int) $row->business_id] = ['name' => $row->name, 'email' => $row->email];
        }

        $missing = array_values(array_diff($businessIds, array_keys($owners)));

        if ($missing !== []) {
            $legacy = DB::table('business_members')
                ->join('member_roles', 'member_roles.business_member_id', '=', 'business_members.id')
                ->join('roles', 'roles.id', '=', 'member_roles.role_id')
                ->join('users', 'users.id', '=', 'business_members.user_id')
                ->whereIn('business_members.business_id', $missing)
                ->where('roles.template', 'owner')
                ->where('business_members.status', BusinessMember::STATUS_ACTIVE)
                ->orderBy('business_members.id')
                ->get(['business_members.business_id', 'users.name', 'users.email']);

            foreach ($legacy as $row) {
                $owners[(int) $row->business_id] ??= ['name' => $row->name, 'email' => $row->email];
            }
        }

        return $owners;
    }

    /**
     * @param  array<int, int>  $businessIds
     * @return array<int, int>
     */
    private static function memberCountsFor(array $businessIds): array
    {
        if ($businessIds === []) {
            return [];
        }

        return DB::table('business_members')
            ->whereIn('business_id', $businessIds)
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->groupBy('business_id')
            ->selectRaw('business_id, COUNT(*) as total')
            ->pluck('total', 'business_id')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    /**
     * @param  array<int, int>  $businessIds
     * @return array<int, int> business id => max sessions.last_activity
     */
    private static function lastActivityForBusinesses(array $businessIds): array
    {
        if ($businessIds === []) {
            return [];
        }

        return DB::table('sessions')
            ->join('business_members', 'business_members.user_id', '=', 'sessions.user_id')
            ->whereIn('business_members.business_id', $businessIds)
            ->groupBy('business_members.business_id')
            ->selectRaw('business_members.business_id as business_id, MAX(sessions.last_activity) as last_activity')
            ->pluck('last_activity', 'business_id')
            ->map(fn ($value): int => (int) $value)
            ->all();
    }

    /**
     * @param  array<int, int>  $userIds
     * @return array<int, int> user id => max sessions.last_activity
     */
    private static function lastActivityForUsers(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return DB::table('sessions')
            ->whereIn('user_id', $userIds)
            ->groupBy('user_id')
            ->selectRaw('user_id, MAX(last_activity) as last_activity')
            ->pluck('last_activity', 'user_id')
            ->map(fn ($value): int => (int) $value)
            ->all();
    }
}
