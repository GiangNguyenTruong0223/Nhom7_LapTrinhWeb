<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whs_receipts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('source_module', 64);
            $t->string('source_id', 64);
            $t->unsignedInteger('source_version')->default(1);
            $t->string('business_key', 160)->unique();
            $t->string('idempotency_key', 160)->unique();
            $t->string('payload_hash', 64);
            $t->uuid('warehouse_id');
            $t->string('status', 32)->default('draft');
            $t->string('created_by', 64);
            $t->string('confirmed_by', 64)->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->timestamps();
            $t->index(['warehouse_id', 'status']);
        });

        Schema::create('whs_receipt_lines', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('receipt_id')->constrained('whs_receipts')->cascadeOnDelete();
            $t->string('source_line_id', 64);
            $t->string('sku', 64);
            $t->string('uom', 16)->default('EA');
            $t->decimal('quantity', 18, 3);
            $t->timestamps();
            $t->unique(['receipt_id', 'source_line_id'], 'whs_receipt_source_line');
        });

        Schema::create('whs_stock_movements', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('receipt_line_id')->nullable()->constrained('whs_receipt_lines');
            $t->decimal('quantity_delta', 18, 3);
            $t->string('movement_type', 16);
            $t->timestamp('posted_at');
            $t->index(['receipt_line_id', 'posted_at']);
        });
    }

    public function down(): void
    {
        foreach (['whs_stock_movements', 'whs_receipt_lines', 'whs_receipts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};