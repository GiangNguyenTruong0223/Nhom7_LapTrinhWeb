<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('whs_stock_reservations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('source_module', 40);
            $t->string('source_id', 100);
            $t->string('warehouse_id', 100);
            $t->string('location_id', 100);
            $t->string('sku', 100);
            $t->string('uom', 32);
            $t->bigInteger('reserved_qty');
            $t->bigInteger('fulfilled_qty')->default(0);
            $t->bigInteger('released_qty')->default(0);
            $t->string('status', 32)->default('active');
            $t->unsignedInteger('version')->default(1);
            $t->string('idempotency_key', 160)->unique();
            $t->char('payload_hash', 64);
            $t->string('created_by', 100);
            $t->dateTime('reserved_at');
            $t->index(['warehouse_id', 'location_id', 'sku'], 'whs_res_lookup');
        });

        Schema::create('whs_stock_dispatches', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('reservation_id')->constrained('whs_stock_reservations');
            $t->bigInteger('dispatched_qty');
            $t->string('idempotency_key', 160)->unique();
            $t->char('payload_hash', 64);
            $t->string('dispatched_by', 100);
            $t->dateTime('dispatched_at');
        });

        Schema::table('whs_stock_movements', function (Blueprint $t) {
            if (!Schema::hasColumn('whs_stock_movements', 'dispatch_id')) {
                $t->foreignUuid('dispatch_id')->nullable()->unique()->constrained('whs_stock_dispatches');
            }
            if (!Schema::hasColumn('whs_stock_movements', 'movement_type')) {
                $t->string('movement_type', 24)->default('receipt')->index();
            }
        });
    }

    public function down(): void
    {
        foreach (['whs_stock_dispatches', 'whs_stock_reservations'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Stop recovery: {$table} contains Inventory records.");
            }
        }

        if (Schema::hasTable('whs_stock_movements')) {
            Schema::table('whs_stock_movements', function (Blueprint $t) {
                if (Schema::hasColumn('whs_stock_movements', 'dispatch_id')) {
                    $t->dropConstrainedForeignId('dispatch_id');
                }
                if (Schema::hasColumn('whs_stock_movements', 'movement_type')) {
                    $t->dropColumn('movement_type');
                }
            });
        }

        Schema::dropIfExists('whs_stock_dispatches');
        Schema::dropIfExists('whs_stock_reservations');
    }
};