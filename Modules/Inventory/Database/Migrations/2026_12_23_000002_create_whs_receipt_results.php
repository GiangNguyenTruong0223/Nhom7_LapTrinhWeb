<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        if (DB::table('whs_receipts')->exists()) {
            throw new RuntimeException('Reconcile existing receipts before adding confirmation IDs.');
        }
        Schema::create('whs_receipt_results', function (Blueprint $t) {
            $t->foreignUuid('receipt_id')->primary()->constrained('whs_receipts');
            $t->string('request_id', 160)->index();
            $t->string('source_event_id', 160)->nullable()->index();
            $t->uuid('event_id')->unique();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('whs_receipt_results') && DB::table('whs_receipt_results')->exists()) {
            throw new RuntimeException('Stop recovery: confirmation IDs are in use.');
        }
        Schema::dropIfExists('whs_receipt_results');
    }
};
