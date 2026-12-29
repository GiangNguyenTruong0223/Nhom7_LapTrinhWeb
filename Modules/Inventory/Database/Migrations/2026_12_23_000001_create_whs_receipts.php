<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('whs_receipts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('source_module', 40);
            $t->string('source_id', 100);
            $t->string('source_version', 100);
            $t->string('warehouse_id', 100);
            $t->string('location_id', 100);
            $t->string('business_key', 160)->unique();
            $t->string('idempotency_key', 160)->unique();
            $t->char('payload_hash', 64);
            $t->string('confirmed_by', 100);
            $t->dateTime('confirmed_at');
            $t->index(['source_module','source_id'], 'whs_receipt_source');
        });
        Schema::create('whs_receipt_lines', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('receipt_id')->constrained('whs_receipts');
            $t->string('source_line_id', 100);
            $t->string('sku', 100);
            $t->string('uom', 32);
            foreach (['expected','received','accepted','rejected'] as $kind) {
                $t->bigInteger($kind.'_qty');
            }
            $t->string('lot', 100)->nullable();
            $t->string('serial', 100)->nullable();
            $t->date('expiry')->nullable();
            $t->string('reason', 500)->nullable();
            $t->unique(['receipt_id','source_line_id'], 'whs_receipt_source_line');
        });
        Schema::create('whs_stock_movements', function (Blueprint $t) {
            $t->uuid('id')->primary();
            // One accepted allocation per receipt line in this slice of MF-01.
            $t->foreignUuid('receipt_line_id')->unique()->constrained('whs_receipt_lines');
            $t->bigInteger('quantity_delta');
            $t->dateTime('posted_at');
        });
    }

    public function down(): void
    {
        foreach (['whs_stock_movements','whs_receipt_lines','whs_receipts'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Stop recovery: $table contains inventory records.");
            }
        }
        Schema::dropIfExists('whs_stock_movements');
        Schema::dropIfExists('whs_receipt_lines');
        Schema::dropIfExists('whs_receipts');
    }
};
