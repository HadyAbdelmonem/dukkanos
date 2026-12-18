<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One DukkanOS now serves several shops, so an order reference is unique per
 * business, not across the whole install: shop B must be able to use a
 * reference shop A happens to have used.
 *
 * Idempotent on purpose: the deployed database already carries the target
 * index (`bridge_receipts_business_id_reference_unique`) because it was
 * applied by hand on 16 Dec 2026 and the migration was never recorded. A
 * plain dropUnique then failed with "no such index:
 * bridge_receipts_reference_unique" and blocked every later migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        [$hasComposite, $hasSingle] = $this->state();

        if ($hasComposite) {
            return;
        }

        Schema::table('bridge_receipts', function (Blueprint $table) use ($hasSingle): void {
            if ($hasSingle) {
                $table->dropUnique(['reference']);
            }

            $table->unique(['business_id', 'reference']);
        });
    }

    public function down(): void
    {
        [$hasComposite, $hasSingle] = $this->state();

        if (! $hasComposite) {
            return;
        }

        Schema::table('bridge_receipts', function (Blueprint $table) use ($hasSingle): void {
            $table->dropUnique(['business_id', 'reference']);

            if (! $hasSingle) {
                $table->unique(['reference']);
            }
        });
    }

    /** @return array{0: bool, 1: bool} [per-business unique exists, reference-only unique exists] */
    private function state(): array
    {
        $hasComposite = false;
        $hasSingle = false;

        foreach (Schema::getIndexes('bridge_receipts') as $index) {
            if (! (bool) ($index['unique'] ?? false)) {
                continue;
            }

            $columns = array_map('strval', (array) $index['columns']);

            if ($columns === ['business_id', 'reference']) {
                $hasComposite = true;
            }

            if ($columns === ['reference']) {
                $hasSingle = true;
            }
        }

        return [$hasComposite, $hasSingle];
    }
};
