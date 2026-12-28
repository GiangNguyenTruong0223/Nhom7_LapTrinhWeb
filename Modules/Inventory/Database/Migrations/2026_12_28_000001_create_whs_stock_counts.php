<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('whs_stock_counts')) {
            Schema::create('whs_stock_counts', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('warehouse_id', 100);
                $table->string('location_id', 100)->nullable();
                $table->string('status', 32)->default('draft');
                $table->dateTime('snapshot_at');
                $table->dateTime('cutoff_at');
                $table->string('idempotency_key', 160)->unique();
                $table->char('payload_hash', 64);
                $table->unsignedInteger('version')->default(1);
                $table->string('created_by', 100);
                $table->string('approved_by', 100)->nullable();
                $table->string('approval_reason', 500)->nullable();
                $table->string('approval_idempotency_key', 160)->nullable();
                $table->char('approval_payload_hash', 64)->nullable();
                $table->dateTime('approved_at')->nullable();
                $table->timestamps();
                $table->index(['warehouse_id', 'location_id', 'status']);
            });
        }

        if (!Schema::hasTable('whs_stock_count_lines')) {
            Schema::create('whs_stock_count_lines', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('count_id')->constrained('whs_stock_counts')->cascadeOnDelete();
                $table->string('sku', 100);
                $table->string('uom', 32);
                $table->string('location_id', 100)->nullable();
                $table->bigInteger('snapshot_qty');
                $table->bigInteger('counted_qty')->nullable();
                $table->bigInteger('recount_qty')->nullable();
                $table->bigInteger('difference_qty')->default(0);
                $table->boolean('recount_required')->default(false);
                $table->string('status', 32)->default('counting');
                $table->unsignedInteger('version')->default(1);
                $table->string('idempotency_key', 160);
                $table->timestamps();
                $table->unique(['count_id', 'sku', 'location_id'], 'whs_count_line_unique');
                $table->unique(['idempotency_key'], 'whs_count_line_idempotency');
            });
        }

        if (!Schema::hasTable('whs_stock_adjustments')) {
            Schema::create('whs_stock_adjustments', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('count_line_id')->constrained('whs_stock_count_lines');
                $table->bigInteger('quantity_delta');
                $table->string('reason', 500);
                $table->string('approved_by', 100);
                $table->string('idempotency_key', 160)->unique();
                $table->char('payload_hash', 64);
                $table->boolean('ledger_posted')->default(false);
                $table->uuid('ledger_movement_id')->nullable();
                $table->dateTime('posted_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (['whs_stock_adjustments', 'whs_stock_count_lines', 'whs_stock_counts'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Stop recovery: $table contains inventory records.");
            }
        }
        Schema::dropIfExists('whs_stock_adjustments');
        Schema::dropIfExists('whs_stock_count_lines');
        Schema::dropIfExists('whs_stock_counts');
    }
};
