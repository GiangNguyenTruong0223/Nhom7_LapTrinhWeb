<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('whs_stock_movements')) {
            return;
        }

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            $indexes = DB::select("SHOW INDEX FROM `whs_stock_movements` WHERE Column_name = 'receipt_line_id' AND Non_unique = 0");
            foreach ($indexes as $idx) {
                $keyName = (string) ($idx->Key_name ?? '');
                if ($keyName !== '' && strtoupper($keyName) !== 'PRIMARY') {
                    try {
                        DB::statement("ALTER TABLE `whs_stock_movements` DROP INDEX `{$keyName}`");
                    } catch (\Throwable $e) {
                    }
                }
            }

            if (Schema::hasColumn('whs_stock_movements', 'receipt_line_id')) {
                $col = DB::selectOne("SHOW COLUMNS FROM `whs_stock_movements` WHERE Field = 'receipt_line_id'");
                if ($col && strtoupper((string) ($col->Null ?? '')) === 'NO') {
                    $type = (string) ($col->Type ?? 'char(36)');
                    DB::statement("ALTER TABLE `whs_stock_movements` MODIFY `receipt_line_id` {$type} NULL");
                }
            }
        }

        if (Schema::hasTable('whs_stock_reservations') && !Schema::hasColumn('whs_stock_reservations', 'payload_hash')) {
            Schema::table('whs_stock_reservations', function (Blueprint $table) {
                $table->string('payload_hash', 64)->nullable();
            });
        }

        if (Schema::hasTable('whs_stock_dispatches') && !Schema::hasColumn('whs_stock_dispatches', 'payload_hash')) {
            Schema::table('whs_stock_dispatches', function (Blueprint $table) {
                $table->string('payload_hash', 64)->nullable();
            });
        }
    }

    public function down(): void
    {
        $allow = filter_var(env('WHS_ALLOW_DESTRUCTIVE_ROLLBACK', false), FILTER_VALIDATE_BOOLEAN);
        if (!$allow) {
            $resCount = Schema::hasTable('whs_stock_reservations') ? DB::table('whs_stock_reservations')->count() : 0;
            $dispCount = Schema::hasTable('whs_stock_dispatches') ? DB::table('whs_stock_dispatches')->count() : 0;
            if ($resCount > 0 || $dispCount > 0) {
                throw new \RuntimeException("Refusing rollback with existing reservations={$resCount}, dispatches={$dispCount}.");
            }
        }

        if (Schema::hasTable('whs_stock_dispatches') && Schema::hasColumn('whs_stock_dispatches', 'payload_hash')) {
            Schema::table('whs_stock_dispatches', function (Blueprint $table) {
                $table->dropColumn('payload_hash');
            });
        }
        if (Schema::hasTable('whs_stock_reservations') && Schema::hasColumn('whs_stock_reservations', 'payload_hash')) {
            Schema::table('whs_stock_reservations', function (Blueprint $table) {
                $table->dropColumn('payload_hash');
            });
        }
    }
};