<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('whs_transfer_actions')) {
            return;
        }

        Schema::create('whs_transfer_actions', function (Blueprint $table): void {
            $table->string('id', 64)->primary();
            $table->string('transfer_id', 64)->index();
            $table->string('action_type', 40);
            $table->string('idempotency_key', 160);
            $table->char('content_hash', 64);
            $table->longText('response_json');
            $table->string('performed_by', 64);
            $table->timestamps();

            $table->unique(
                ['transfer_id', 'action_type', 'idempotency_key'],
                'whs_transfer_actions_unique_key'
            );
            $table->index(['transfer_id', 'action_type'], 'whs_transfer_actions_lookup_idx');

            if (Schema::hasTable('whs_transfers')) {
                $table->foreign('transfer_id', 'whs_transfer_actions_transfer_fk')
                    ->references('id')
                    ->on('whs_transfers')
                    ->cascadeOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('whs_transfer_actions')) {
            return;
        }

        if (DB::table('whs_transfer_actions')->exists()) {
            throw new \RuntimeException('Stop recovery: whs_transfer_actions contains data; refusing destructive rollback.');
        }

        Schema::dropIfExists('whs_transfer_actions');
    }
};
