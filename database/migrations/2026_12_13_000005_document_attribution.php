<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 20 (Platform Roadmap v1, F20.1/F20.2/F20.7, Appendix C,
 * P20-ADR-01, P17-ADR-07/08): document attribution.
 *
 * - `posted_by` (+ `posted_at` where the table had none, +
 *   `posted_by_backfilled_at`) on every document with a posting /
 *   making-effective step. Internal transfers and stock movements
 *   get no new column (Appendix C: complete / derived), and line
 *   and split rows inherit their document's attribution.
 * - The money confirmer reuses `approved_by` where it already
 *   exists (payments, cash movements, stock adjustments, internal
 *   transfers, purchase orders, stock transfers); no
 *   `confirmed_by` column is added. `approved_at` is added beside
 *   it so the screen can show when the confirmation happened.
 * - Backfill (P17-ADR-07): existing documents in an effective
 *   state get `posted_by = created_by`, stamped in
 *   `posted_by_backfilled_at` so an inferred value is never
 *   presented as observed. Drafts and cancelled documents keep
 *   `posted_by` null. Reversed documents were posted before they
 *   were reversed, so they are backfilled too. Payments and cash
 *   movements were confirmed by their creator at recording time,
 *   so their `approved_by`/`approved_at` are backfilled from
 *   `created_by`/`created_at` in the same pass.
 * - The backfill is audited once per business (row counts in the
 *   audit payload) and is reversible: `down()` drops every column
 *   this migration added.
 */
return new class extends Migration
{
    /**
     * table => [status column, effective statuses for backfill,
     *           table already has posted_at]
     *
     * @var array<string, array{0: string, 1: list<string>, 2: bool}>
     */
    private array $postedTables = [
        'sales_invoices' => ['status', ['posted'], true],
        'purchase_invoices' => ['status', ['posted'], true],
        'quotations' => ['status', ['sent', 'accepted', 'expired', 'rejected'], false],
        'sales_orders' => ['status', ['confirmed', 'partially_fulfilled', 'fulfilled'], false],
        'sales_returns' => ['status', ['posted'], false],
        'purchase_returns' => ['status', ['posted'], false],
        'payments' => ['status', ['posted', 'reversed'], false],
        'expenses' => ['status', ['unpaid', 'partially_paid', 'paid'], false],
        'stock_adjustments' => ['status', ['posted', 'reversed'], false],
        'journal_entries' => ['status', ['posted', 'reversed'], false],
        'cash_account_movements' => ['posting_status', ['posted', 'reversed'], false],
        'purchase_receipts' => ['status', ['posted'], false],
        'consignment_returns' => ['status', ['posted'], false],
        'consignment_receipts' => ['status', ['received'], false],
        'landed_cost_documents' => ['status', ['posted'], true],
        'owner_transactions' => ['status', ['posted', 'reversed'], false],
    ];

    /**
     * Tables whose confirmer column is the existing `approved_by`.
     *
     * @var list<string>
     */
    private array $approvedAtTables = [
        'payments',
        'cash_account_movements',
        'stock_adjustments',
        'internal_transfers',
        'purchase_orders',
        'stock_transfers',
    ];

    public function up(): void
    {
        // Guarded per column so a run that failed mid-way (DDL is
        // not transactional) can simply be run again.
        foreach ($this->postedTables as $table => [, , $hasPostedAt]) {
            if (! Schema::hasColumn($table, 'posted_by')) {
                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
                    $blueprint->index('posted_by');
                });
            }
            if (! $hasPostedAt && ! Schema::hasColumn($table, 'posted_at')) {
                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->timestamp('posted_at')->nullable();
                });
            }
            if (! Schema::hasColumn($table, 'posted_by_backfilled_at')) {
                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->timestamp('posted_by_backfilled_at')->nullable();
                });
            }
        }

        foreach ($this->approvedAtTables as $table) {
            if (! Schema::hasColumn($table, 'approved_at')) {
                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->timestamp('approved_at')->nullable();
                });
            }
        }

        $this->backfill();
    }

    public function down(): void
    {
        foreach ($this->approvedAtTables as $table) {
            if (Schema::hasColumn($table, 'approved_at')) {
                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->dropColumn('approved_at');
                });
            }
        }

        foreach ($this->postedTables as $table => [, , $hasPostedAt]) {
            Schema::table($table, function (Blueprint $blueprint) use ($table, $hasPostedAt): void {
                if (Schema::hasColumn($table, 'posted_by')) {
                    $blueprint->dropIndex($table.'_posted_by_index');
                    $blueprint->dropConstrainedForeignId('posted_by');
                }
                if (Schema::hasColumn($table, 'posted_by_backfilled_at')) {
                    $blueprint->dropColumn('posted_by_backfilled_at');
                }
                if (! $hasPostedAt && Schema::hasColumn($table, 'posted_at')) {
                    $blueprint->dropColumn('posted_at');
                }
            });
        }
    }

    private function backfill(): void
    {
        $now = now();
        /** @var array<int, array<string, int>> $countsByBusiness */
        $countsByBusiness = [];
        $skippedByBusiness = [];

        foreach ($this->postedTables as $table => [$statusColumn, $effective]) {
            // A document whose creator account was deleted keeps
            // posted_by null by design: copying an orphaned id
            // would violate the new foreign key.
            $rows = DB::table($table)
                ->whereIn($statusColumn, $effective)
                ->whereNull('posted_by')
                ->whereNotNull('created_by')
                ->whereIn('created_by', DB::table('users')->select('id'))
                ->get(['id', 'business_id']);

            foreach ($rows as $row) {
                $businessId = (int) $row->business_id;
                $countsByBusiness[$businessId][$table] = ($countsByBusiness[$businessId][$table] ?? 0) + 1;
            }

            $skipped = DB::table($table)
                ->whereIn($statusColumn, $effective)
                ->whereNull('posted_by')
                ->whereNotNull('created_by')
                ->whereNotIn('created_by', DB::table('users')->select('id'))
                ->get(['business_id']);
            foreach ($skipped as $row) {
                $businessId = (int) $row->business_id;
                $skippedByBusiness[$businessId][$table] = ($skippedByBusiness[$businessId][$table] ?? 0) + 1;
            }

            DB::table($table)
                ->whereIn($statusColumn, $effective)
                ->whereNull('posted_by')
                ->whereNotNull('created_by')
                ->whereIn('created_by', DB::table('users')->select('id'))
                ->update([
                    'posted_by' => DB::raw('created_by'),
                    'posted_by_backfilled_at' => $now,
                ]);
        }

        // Money documents confirmed at recording time: the creator
        // received / paid the money, so the confirmer is the
        // creator and the confirmation time is the creation time.
        foreach (['payments', 'cash_account_movements'] as $table) {
            DB::table($table)
                ->whereNull('approved_by')
                ->whereNotNull('created_by')
                ->whereIn('created_by', DB::table('users')->select('id'))
                ->update([
                    'approved_by' => DB::raw('created_by'),
                    'approved_at' => DB::raw('created_at'),
                ]);
        }

        if (! Schema::hasTable('audit_logs') || ! Schema::hasTable('businesses')) {
            return;
        }

        foreach (array_keys($countsByBusiness + $skippedByBusiness) as $businessId) {
            $counts = $countsByBusiness[$businessId] ?? [];
            DB::table('audit_logs')->insert([
                'business_id' => $businessId,
                'user_id' => null,
                'auditable_type' => 'App\\Modules\\Business\\Models\\Business',
                'auditable_id' => $businessId,
                'action' => 'attribution.backfilled',
                'changes' => json_encode([
                    'posted_by_backfilled' => $counts,
                    'skipped_creator_deleted' => $skippedByBusiness[$businessId] ?? [],
                    'total' => array_sum($counts),
                ]),
                'ip_address' => null,
                'user_agent' => null,
                'created_at' => $now,
            ]);
        }
    }
};
