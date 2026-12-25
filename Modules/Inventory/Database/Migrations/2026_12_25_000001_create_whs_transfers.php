<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('whs_transfers')) {
            Schema::create('whs_transfers', function (Blueprint $table) {
                $table->string('id', 64)->primary();
                $table->string('transfer_ref', 64);
                $table->string('source_warehouse_id', 64);
                $table->string('source_location_id', 64);
                $table->string('dest_warehouse_id', 64);
                $table->string('dest_location_id', 64);
                $table->string('status', 32); // draft | in_transit | partially_received | completed | reversed
                $table->unsignedInteger('version')->default(1);
                $table->string('business_key', 160)->unique();
                $table->string('idempotency_key', 160)->unique();
                $table->char('content_hash', 64);
                $table->string('original_transfer_id', 64)->nullable();
                $table->string('reason', 500)->nullable();
                $table->string('created_by', 64);
                $table->timestamp('dispatched_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->index(['source_warehouse_id', 'status'], 'whs_transfers_src_status_idx');
                $table->index(['dest_warehouse_id', 'status'], 'whs_transfers_dst_status_idx');
            });
        }

        if (!Schema::hasTable('whs_transfer_lines')) {
            Schema::create('whs_transfer_lines', function (Blueprint $table) {
                $table->string('id', 64)->primary();
                $table->string('transfer_id', 64);
                $table->string('sku_id', 64);
                $table->string('uom', 16);
                $table->decimal('dispatched_qty', 18, 4)->default(0);
                $table->decimal('received_qty', 18, 4)->default(0);
                $table->decimal('discrepancy_qty', 18, 4)->default(0);
                $table->string('reconciliation_status', 32)->nullable(); // pending_reconciliation | resolved
                $table->timestamps();

                $table->foreign('transfer_id')
                    ->references('id')
                    ->on('whs_transfers')
                    ->cascadeOnDelete();
                $table->index(['transfer_id', 'sku_id'], 'whs_transfer_lines_xfer_sku_idx');
            });
        }

        if (!Schema::hasTable('whs_transfer_movements')) {
            Schema::create('whs_transfer_movements', function (Blueprint $table) {
                $table->string('id', 64)->primary();
                $table->string('transfer_id', 64);
                $table->string('transfer_line_id', 64)->nullable();
                $table->string('leg', 32); // source_out | in_transit_in | in_transit_out | dest_in | reversal_in_transit | reversal_source
                $table->string('warehouse_id', 64);
                $table->string('location_id', 64);
                $table->string('sku_id', 64);
                $table->decimal('qty_delta', 18, 4);
                $table->string('idempotency_key', 160);
                $table->string('reference_movement_id', 64)->nullable();
                $table->string('performed_by', 64);
                $table->timestamp('recorded_at');

                $table->unique(['transfer_id', 'leg', 'idempotency_key'], 'whs_xfer_mov_idem_uniq');
                $table->index(['transfer_id', 'leg'], 'whs_xfer_mov_xfer_leg_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (['whs_transfer_movements', 'whs_transfer_lines', 'whs_transfers'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Stop recovery: {$table} contains ledger/audit data.");
            }
        }
        Schema::dropIfExists('whs_transfer_movements');
        Schema::dropIfExists('whs_transfer_lines');
        Schema::dropIfExists('whs_transfers');
    }
};
