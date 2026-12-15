<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Converts `cable_rolls.warehouse_name` (a
// string, F3.12) to a real `warehouse_id`
// FK (F6.1): the column is added, backfilled
// by matching the name to a warehouse of the
// same business, then the name column is
// dropped. Unmatched rolls keep a null
// warehouse — they are unassigned, not lost.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cable_rolls', function (Blueprint $table): void {
            $table->foreignId('warehouse_id')->nullable()->after('receipt_reference')->constrained('warehouses')->nullOnDelete();
        });

        $rolls = DB::table('cable_rolls')->select('id', 'business_id', 'warehouse_name')->get();
        foreach ($rolls as $roll) {
            $warehouseId = DB::table('warehouses')
                ->where('business_id', $roll->business_id)
                ->where('name', $roll->warehouse_name)
                ->value('id');

            if ($warehouseId !== null) {
                DB::table('cable_rolls')->where('id', $roll->id)->update(['warehouse_id' => $warehouseId]);
            }
        }

        Schema::table('cable_rolls', function (Blueprint $table): void {
            $table->dropColumn('warehouse_name');
        });
    }

    public function down(): void
    {
        Schema::table('cable_rolls', function (Blueprint $table): void {
            $table->string('warehouse_name', 128)->nullable()->after('receipt_reference');
        });

        $rolls = DB::table('cable_rolls')->select('id', 'warehouse_id')->get();
        foreach ($rolls as $roll) {
            if ($roll->warehouse_id === null) {
                continue;
            }

            $name = DB::table('warehouses')->where('id', $roll->warehouse_id)->value('name');

            if ($name !== null) {
                DB::table('cable_rolls')->where('id', $roll->id)->update(['warehouse_name' => $name]);
            }
        }

        Schema::table('cable_rolls', function (Blueprint $table): void {
            $table->dropForeign(['warehouse_id']);
            $table->dropColumn('warehouse_id');
        });
    }
};
