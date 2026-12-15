<?php

declare(strict_types=1);

namespace App\Shared\Attribution;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Phase 20 (F20.4/F20.5/F20.6, P20-ADR-01): the one attribution
 * block every document screen, the audit document view and the
 * by-user reports read from. Entries are built from the document
 * row itself — creator, poster, confirmer (the existing
 * `approved_by` column) and any other actor columns the document
 * carries — so screen, activity log and report can never name
 * different people for the same fact.
 *
 * A backfilled poster is flagged (`backfilled: true`) and never
 * presented as observed (P17-ADR-07). Names resolve from the user
 * record even after the member is removed; the role is the
 * member's current role in this business, or null when they are
 * no longer a member. Timestamps are ISO strings; the screen
 * formats them dd/mm/yyyy.
 */
final class AttributionPresenter
{
    /**
     * Actor column => [entry key, timestamp column].
     * `approved_by` is presented as the confirmer; its label key
     * stays `approved_by` and the screen words it per document
     * (confirmed/received for money, approved elsewhere).
     *
     * @var array<string, array{0: string, 1: string|null}>
     */
    private const ACTOR_COLUMNS = [
        'created_by' => ['created_by', 'created_at'],
        'posted_by' => ['posted_by', 'posted_at'],
        'approved_by' => ['confirmed_by', 'approved_at'],
        'cancelled_by' => ['cancelled_by', 'cancelled_at'],
        'dispatched_by' => ['dispatched_by', 'dispatched_at'],
        'received_by' => ['received_by', 'received_at'],
        'reversed_by' => ['reversed_by', 'reversed_at'],
        'reviewed_by' => ['reviewed_by', 'reviewed_at'],
        'applied_by' => ['applied_by', null],
        'counted_by' => ['counted_by', null],
        'opened_by' => ['opened_by', 'opened_at'],
        'closed_by' => ['closed_by', 'closed_at'],
        'voided_by' => ['voided_by', 'voided_at'],
    ];

    /**
     * @param  list<array{key: string, user_id: int|null, at: CarbonInterface|string|null, document_number?: string|null}>  $extra
     *                                                                                                                              Extra entries that live on a related row (e.g. the payment that
     *                                                                                                                              collected a sales invoice), shown in the same block.
     * @return list<array{key: string, column: string, user: array{id: int, name: string, role: string|null}|null, at: string|null, backfilled: bool, document_number: string|null}>
     */
    public static function for(Model $document, Business $business, array $extra = []): array
    {
        $attributes = $document->getAttributes();
        $pending = [];

        foreach (self::ACTOR_COLUMNS as $column => [$key, $atColumn]) {
            if (! array_key_exists($column, $attributes)) {
                continue;
            }
            $userId = $attributes[$column] === null ? null : (int) $attributes[$column];
            if ($userId === null && $column !== 'posted_by') {
                continue;
            }
            $pending[] = [
                'key' => $key,
                'column' => $column,
                'user_id' => $userId,
                'at' => $atColumn !== null ? $document->getAttribute($atColumn) : null,
                'backfilled' => $column === 'posted_by'
                    && ($attributes['posted_by_backfilled_at'] ?? null) !== null,
                'document_number' => null,
            ];
        }

        foreach ($extra as $entry) {
            $pending[] = [
                'key' => $entry['key'],
                'column' => $entry['key'],
                'user_id' => $entry['user_id'],
                'at' => $entry['at'],
                'backfilled' => false,
                'document_number' => $entry['document_number'] ?? null,
            ];
        }

        $userIds = array_values(array_unique(array_filter(
            array_map(fn (array $entry): ?int => $entry['user_id'], $pending),
        )));
        $names = self::userNames($userIds);
        $roles = self::memberRoles($business, $userIds);

        return array_map(fn (array $entry): array => [
            'key' => $entry['key'],
            'column' => $entry['column'],
            'user' => $entry['user_id'] === null ? null : [
                'id' => $entry['user_id'],
                'name' => $names[$entry['user_id']] ?? '—',
                'role' => $roles[$entry['user_id']] ?? null,
            ],
            'at' => self::iso($entry['at']),
            'backfilled' => $entry['backfilled'],
            'user_deleted' => $entry['user_id'] !== null && ! isset($names[$entry['user_id']]),
            'document_number' => $entry['document_number'],
        ], $pending);
    }

    /**
     * Display names for report rows: the same user record the
     * screen block reads, keyed by user id.
     *
     * @param  list<int>  $userIds
     * @return array<int, string>
     */
    public static function userNames(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return User::query()
            ->whereIn('id', $userIds)
            ->pluck('name', 'id')
            ->map(fn ($name): string => (string) $name)
            ->all();
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, string>
     */
    private static function memberRoles(Business $business, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $roles = [];
        $members = BusinessMember::query()
            ->where('business_id', $business->getKey())
            ->whereIn('user_id', $userIds)
            ->with('roles:id,name')
            ->get();

        foreach ($members as $member) {
            $role = $member->roles->first();
            if ($role !== null) {
                $roles[(int) $member->user_id] = (string) $role->name;
            }
        }

        return $roles;
    }

    private static function iso(mixed $value): ?string
    {
        if ($value instanceof CarbonInterface) {
            return $value->toIso8601String();
        }

        return is_string($value) && $value !== '' ? $value : null;
    }
}
