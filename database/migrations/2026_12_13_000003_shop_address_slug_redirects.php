<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Phase 18 (Platform Roadmap v1, F18.1/F18.7, P18-ADR-01):
 *
 * - `business_slug_redirects`: a renamed shop's old slug keeps
 *   redirecting to the new address for 30 days. `old_slug` is
 *   unique — while a redirect row is live, no other shop may take
 *   that slug (enforced in Subdomain::availability()).
 * - Backfill: every legacy business with a null `subdomain` gets
 *   one, so every shop has an address `/s/<slug>` the moment this
 *   ships. The slug comes from the shop name when it slugifies to
 *   something usable, otherwise `shop-<id>`; collisions and
 *   reserved words get a numeric suffix. The unique index on
 *   `businesses.subdomain` (Phase 17) stays the final arbiter.
 */
return new class extends Migration
{
    /** Mirrors Subdomain::RESERVED at Phase 18; migrations never import app code. */
    private const RESERVED = [
        'www', 'api', 'app', 'admin', 'platform', 'mail', 'smtp',
        'static', 'assets', 'support', 'billing', 'status',
        's', 'login', 'logout', 'businesses', 'setup', 'invites',
        'health', 'up', 'help', 'profile', 'sessions', 'two-factor',
        'forgot-password', 'reset-password', 'locale', 'pwa',
        'manifest', 'sw', 'einvoice', 'dukkan',
    ];

    public function up(): void
    {
        Schema::create('business_slug_redirects', function (Blueprint $table): void {
            $table->id();
            $table->string('old_slug', 63)->unique();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        $this->backfillSubdomains();
    }

    public function down(): void
    {
        Schema::dropIfExists('business_slug_redirects');
        // Backfilled subdomains are left in place: they are shop
        // addresses people may already hold, and dropping them
        // would silently break those links.
    }

    private function backfillSubdomains(): void
    {
        $taken = DB::table('businesses')
            ->whereNotNull('subdomain')
            ->pluck('subdomain')
            ->map(fn ($slug): string => Str::lower((string) $slug))
            ->flip()
            ->all();

        $legacy = DB::table('businesses')
            ->whereNull('subdomain')
            ->orderBy('id')
            ->get(['id', 'name']);

        foreach ($legacy as $row) {
            $base = trim(substr(Str::slug((string) $row->name), 0, 30), '-');

            if (strlen($base) < 3 || in_array($base, self::RESERVED, true)) {
                $base = 'shop-'.$row->id;
            }

            $candidate = $base;
            $suffix = 2;

            while (isset($taken[$candidate]) || in_array($candidate, self::RESERVED, true)) {
                $tail = '-'.$suffix;
                $candidate = trim(substr($base, 0, 30 - strlen($tail)), '-').$tail;
                $suffix++;
            }

            DB::table('businesses')
                ->where('id', $row->id)
                ->update(['subdomain' => $candidate]);

            $taken[$candidate] = true;
        }
    }
};
