<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Business\Models\BackupPoint;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;

/**
 * The pilot checklist (F12.14). Seven items are LIVE — computed
 * from real state (a posted opening-balances journal, a staff
 * member enrolled, the support contact, the accountant reviewer,
 * a recent successful backup, the print footer, the owner's 2FA).
 * Three items are ATTESTATIONS — inherently human (the guide was
 * read, the rollback was rehearsed, the discrepancy log is
 * rehearsed), so the owner ticks them and the attestation is
 * stored with the timestamp + the user. The checklist REPORTS;
 * it never signs the Phase 12 gate.
 */
final class PilotChecklistService
{
    /** Items that can only be attested by the owner. */
    public const ATTESTATION_ITEMS = ['guide_read', 'rollback_rehearsed', 'discrepancy_log'];

    /** @return array{items: list<array{id: string, source: string, done: bool, evidence: string|null, attested_at: string|null, attested_by: string|null}>, done: int, total: int, signed: bool} */
    public function forBusiness(Business $business): array
    {
        $items = [
            $this->live('opening_balances', $this->openingBalances($business)),
            $this->live('staff_roles', $this->staffRoles($business)),
            $this->live('support_contact', $this->supportContact($business)),
            $this->live('accountant_reviewer', $this->accountantReviewer($business)),
            $this->live('hourly_backups', $this->hourlyBackups($business)),
            $this->live('printing_configured', $this->printingConfigured($business)),
            $this->live('owner_2fa', $this->ownerTwoFactor($business)),
        ];

        foreach (self::ATTESTATION_ITEMS as $id) {
            $items[] = $this->attestation($business, $id);
        }

        $done = count(array_filter($items, fn (array $item): bool => $item['done']));

        return [
            'items' => $items,
            'done' => $done,
            'total' => count($items),
            'signed' => $done === count($items),
        ];
    }

    /**
     * Toggles one attestation item (owner only — the controller
     * enforces it). Returns true when the item is now attested.
     */
    public function toggleAttestation(Business $business, string $item, User $actor): bool
    {
        if (! in_array($item, self::ATTESTATION_ITEMS, true)) {
            throw new \InvalidArgumentException("{$item} is not an attestation item.");
        }

        $settings = $business->settings()->firstOrFail();
        $attestations = $settings->pilot_attestations ?? [];

        if (isset($attestations[$item])) {
            unset($attestations[$item]);
            $settings->update(['pilot_attestations' => $attestations === [] ? null : $attestations]);

            AuditLogger::record('support.pilot_item_unattested', $business, ['item' => $item], $actor, (int) $business->getKey());

            return false;
        }

        $attestations[$item] = [
            'attested_at' => CarbonImmutable::now()->toIso8601String(),
            'user_id' => (int) $actor->getKey(),
        ];
        $settings->update(['pilot_attestations' => $attestations]);

        AuditLogger::record('support.pilot_item_attested', $business, ['item' => $item], $actor, (int) $business->getKey());

        return true;
    }

    /** @return array{done: bool, evidence: string|null} */
    private function openingBalances(Business $business): array
    {
        $entry = JournalEntry::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'opening_balances')
            ->where('status', JournalEntry::STATUS_POSTED)
            ->orderBy('id', 'desc')
            ->first();

        return [
            'done' => $entry !== null,
            'evidence' => $entry === null ? null : (string) $entry->document_number,
        ];
    }

    /** @return array{done: bool, evidence: string|null} */
    private function staffRoles(Business $business): array
    {
        $owner = $this->ownerUser($business);

        $count = BusinessMember::query()
            ->where('business_id', $business->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->when($owner !== null, fn ($query) => $query->where('user_id', '!=', $owner->getKey()))
            ->count();

        return [
            'done' => $count > 0,
            'evidence' => $count > 0 ? (string) $count : null,
        ];
    }

    /** @return array{done: bool, evidence: string|null} */
    private function supportContact(Business $business): array
    {
        $name = $business->settings()->first()?->support_contact_name;

        return [
            'done' => is_string($name) && $name !== '',
            'evidence' => is_string($name) && $name !== '' ? $name : null,
        ];
    }

    /** @return array{done: bool, evidence: string|null} */
    private function accountantReviewer(Business $business): array
    {
        $name = $business->settings()->first()?->accountant_reviewer;

        return [
            'done' => is_string($name) && $name !== '',
            'evidence' => is_string($name) && $name !== '' ? $name : null,
        ];
    }

    /** @return array{done: bool, evidence: string|null} */
    private function hourlyBackups(Business $business): array
    {
        $last = BackupPoint::query()
            ->where('business_id', $business->getKey())
            ->where('status', BackupPoint::STATUS_SUCCEEDED)
            ->orderBy('intended_at', 'desc')
            ->first();

        $done = $last !== null
            && abs(CarbonImmutable::now()->diffInMinutes($last->intended_at)) <= 120;

        return [
            'done' => $done,
            'evidence' => $last === null ? null : $last->intended_at->toIso8601String(),
        ];
    }

    /** @return array{done: bool, evidence: string|null} */
    private function printingConfigured(Business $business): array
    {
        $footer = $business->settings()->first()?->print_footer_text;

        return [
            'done' => is_string($footer) && $footer !== '',
            'evidence' => is_string($footer) && $footer !== '' ? $footer : null,
        ];
    }

    /** @return array{done: bool, evidence: string|null} */
    private function ownerTwoFactor(Business $business): array
    {
        $owner = $this->ownerUser($business);

        return [
            'done' => $owner !== null && $owner->two_factor_confirmed_at !== null,
            'evidence' => null,
        ];
    }

    private function ownerUser(Business $business): ?User
    {
        $member = BusinessMember::query()
            ->where('business_id', $business->getKey())
            ->where('status', BusinessMember::STATUS_ACTIVE)
            ->whereHas('memberRoles.role', fn ($query) => $query->where('template', RoleTemplates::TEMPLATE_OWNER))
            ->first();

        return $member?->user;
    }

    /**
     * @param  array{done: bool, evidence: string|null}  $result
     * @return array{id: string, source: string, done: bool, evidence: string|null, attested_at: null, attested_by: null}
     */
    private function live(string $id, array $result): array
    {
        return [
            'id' => $id,
            'source' => 'live',
            'done' => $result['done'],
            'evidence' => $result['evidence'],
            'attested_at' => null,
            'attested_by' => null,
        ];
    }

    /** @return array{id: string, source: string, done: bool, evidence: string|null, attested_at: string|null, attested_by: string|null} */
    private function attestation(Business $business, string $id): array
    {
        $record = $business->settings()->first()?->pilot_attestations[$id] ?? null;
        $attestedAt = is_array($record) ? $record['attested_at'] : null;
        $attestedBy = null;

        if (is_array($record)) {
            $attestedBy = User::query()->find($record['user_id'])?->name;
        }

        return [
            'id' => $id,
            'source' => 'attestation',
            'done' => $attestedAt !== null,
            'evidence' => $attestedAt,
            'attested_at' => $attestedAt,
            'attested_by' => $attestedBy,
        ];
    }
}
