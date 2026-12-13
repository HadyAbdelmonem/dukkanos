<?php

declare(strict_types=1);

namespace App\Modules\Platform\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Platform\Models\BusinessSlugRedirect;
use Illuminate\Support\Str;

/**
 * Shop slug rules (Phase 17 stores the value, F17.4; Phase 18
 * resolves tenants by it at the shop address `/s/<slug>`,
 * F18.1–F18.3, P18-ADR-01).
 *
 * Lowercase, 3–30 chars, `[a-z0-9-]`, no leading/trailing hyphen,
 * never a reserved word. Uniqueness is the database unique index;
 * the checks here only produce a friendly validation error first.
 */
final class Subdomain
{
    /**
     * Reserved words (F18.1): the roadmap list plus every
     * top-level path the app itself owns, so a slug can never
     * shadow a real route today or a subdomain tomorrow.
     *
     * @var array<int, string>
     */
    public const RESERVED = [
        'www', 'api', 'app', 'admin', 'platform', 'mail', 'smtp',
        'static', 'assets', 'support', 'billing', 'status',
        's', 'login', 'logout', 'businesses', 'setup', 'invites',
        'health', 'up', 'help', 'profile', 'sessions', 'two-factor',
        'forgot-password', 'reset-password', 'locale', 'pwa',
        'manifest', 'sw', 'einvoice', 'dukkan',
    ];

    public const PATTERN = '/^[a-z0-9](?:[a-z0-9-]{1,28}[a-z0-9])$/';

    public static function isValid(string $subdomain): bool
    {
        return preg_match(self::PATTERN, $subdomain) === 1
            && ! in_array($subdomain, self::RESERVED, true);
    }

    /**
     * Why a slug cannot be taken, as a `platform.*` language key,
     * or null when it is free (F18.1/F18.7). Server-side truth for
     * the live availability check and the rename action; the
     * database unique index still arbitrates concurrent creates.
     * A slug retired by a rename stays unavailable to other shops
     * while its 30-day redirect is live; its own shop may reclaim
     * it.
     */
    public static function unavailableReason(string $subdomain, ?int $exceptBusinessId = null): ?string
    {
        if (preg_match(self::PATTERN, $subdomain) !== 1) {
            return 'platform.subdomain_invalid';
        }

        if (in_array($subdomain, self::RESERVED, true)) {
            return 'platform.subdomain_reserved';
        }

        $taken = Business::query()
            ->where('subdomain', $subdomain)
            ->when($exceptBusinessId !== null, fn ($query) => $query->whereKeyNot($exceptBusinessId))
            ->exists();

        if ($taken) {
            return 'platform.subdomain_taken';
        }

        $redirected = BusinessSlugRedirect::query()
            ->where('old_slug', $subdomain)
            ->where('expires_at', '>', now())
            ->when($exceptBusinessId !== null, fn ($query) => $query->where('business_id', '!=', $exceptBusinessId))
            ->exists();

        return $redirected ? 'platform.subdomain_taken' : null;
    }

    /**
     * Generate a free subdomain from the shop name. Arabic names
     * transliterate poorly, so a name with no usable Latin slug
     * falls back to `shop-<random>`; collisions get a numeric
     * suffix. The unique index remains the final arbiter.
     */
    public static function generate(string $shopName): string
    {
        $base = Str::slug($shopName);
        $base = trim(substr($base, 0, 30), '-');

        if (strlen($base) < 3 || in_array($base, self::RESERVED, true)) {
            $base = 'shop-'.Str::lower(Str::random(6));
        }

        $candidate = $base;
        $suffix = 2;

        while (self::unavailableReason($candidate) !== null) {
            $tail = '-'.$suffix;
            $candidate = trim(substr($base, 0, 30 - strlen($tail)), '-').$tail;
            $suffix++;
        }

        return $candidate;
    }
}
