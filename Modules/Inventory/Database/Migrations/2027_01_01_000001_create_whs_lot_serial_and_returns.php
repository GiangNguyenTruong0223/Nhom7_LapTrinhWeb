<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('whs_lot_serial_records', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('sku', 100);
            $t->string('lot', 100)->nullable();
            $t->string('serial', 100)->nullable();
            $t->string('uom', 32);
            $t->string('warehouse_id', 100);
            $t->string('location_id', 100);
            $t->string('status', 32); // available, quarantine, scrapped, issued
            $t->bigInteger('available_qty')->default(0);
            $t->bigInteger('quarantine_qty')->default(0);
            $t->date('expiry')->nullable();
            $t->foreignUuid('receipt_line_id')->nullable()->constrained('whs_receipt_lines');
            $t->unsignedBigInteger('version')->default(1);
            $t->dateTime('created_at');
            $t->dateTime('updated_at');

            $t->index(['sku', 'lot'], 'whs_ls_sku_lot');
            $t->index(['serial'], 'whs_ls_serial');
            $t->index(['warehouse_id', 'location_id', 'status'], 'whs_ls_wh_loc_status');
        });

        Schema::create('whs_traceability_events', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('lot_serial_id')->constrained('whs_lot_serial_records');
            $t->string('event_type', 40); // receipt, transfer_out, transfer_in, issue, return_received, return_quarantined, return_restocked, return_scrapped
            $t->string('source_module', 40);
            $t->string('source_id', 100);
            $t->string('source_line_id', 100)->nullable();
            $t->string('warehouse_id', 100);
            $t->string('location_id', 100);
            $t->bigInteger('quantity_delta');
            $t->string('stock_bucket', 32); // available, quarantine, scrapped, external
            $t->string('actor_id', 100);
            $t->string('reason', 500)->nullable();
            $t->dateTime('occurred_at');

            $t->index(['lot_serial_id', 'occurred_at'], 'whs_trace_ls_time');
            $t->index(['source_module', 'source_id'], 'whs_trace_source');
        });

        Schema::create('whs_returns', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('source_module', 40);
            $t->string('source_id', 100);
            $t->string('original_order_module', 40)->nullable();
            $t->string('original_order_id', 100)->nullable();
            $t->boolean('source_verified')->default(false);
            $t->string('warehouse_id', 100);
            $t->string('location_id', 100);
            $t->string('business_key', 160)->unique();
            $t->string('idempotency_key', 160)->unique();
            $t->char('payload_hash', 64);
            $t->string('status', 32); // pending_inspection, approved, rejected
            $t->unsignedBigInteger('version')->default(1);
            $t->string('recorded_by', 100);
            $t->dateTime('recorded_at');
            $t->string('approved_by', 100)->nullable();
            $t->dateTime('approved_at', 0)->nullable();
            $t->string('approval_idempotency_key', 160)->nullable()->unique();
            $t->char('approval_payload_hash', 64)->nullable();
            $t->string('ledger_status', 32)->default('pending'); // pending, posted, not_required
            $t->string('notification_status', 32)->default('pending');

            $t->index(['source_module', 'source_id'], 'whs_return_source');
            $t->index(['original_order_module', 'original_order_id'], 'whs_return_orig_order');
        });

        Schema::create('whs_return_lines', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('return_id')->constrained('whs_returns');
            $t->string('source_line_id', 100);
            $t->foreignUuid('lot_serial_id')->nullable()->constrained('whs_lot_serial_records');
            $t->string('sku', 100);
            $t->string('uom', 32);
            $t->bigInteger('returned_qty');
            $t->string('lot', 100)->nullable();
            $t->string('serial', 100)->nullable();
            $t->date('expiry')->nullable();
            $t->string('return_reason', 500);
            $t->string('condition', 32); // good, defective, expired, unverified
            $t->string('disposition', 32); // pending, restock, quarantine, scrap
            $t->string('disposition_reason', 500)->nullable();

            $t->unique(['return_id', 'source_line_id'], 'whs_return_source_line');
        });

        Schema::create('whs_return_audit_logs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('return_id')->constrained('whs_returns');
            $t->string('action', 60);
            $t->string('before_status', 32)->nullable();
            $t->string('after_status', 32);
            $t->string('actor_id', 100);
            $t->string('reason', 500)->nullable();
            $t->dateTime('created_at');

            $t->index(['return_id', 'created_at'], 'whs_return_audit_idx');
        });
    }

    public function down(): void
    {
        $tables = [
            'whs_return_audit_logs',
            'whs_return_lines',
            'whs_returns',
            'whs_traceability_events',
            'whs_lot_serial_records',
        ];
        foreach ($tables as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Stop recovery: $table contains inventory records.");
            }
        }
        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
    }
};
