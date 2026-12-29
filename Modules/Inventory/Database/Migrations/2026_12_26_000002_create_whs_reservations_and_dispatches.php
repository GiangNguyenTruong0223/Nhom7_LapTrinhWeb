<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('whs_stock_reservations')) {
            Schema::create('whs_stock_reservations', function (Blueprint $table) {
                $table->id();
                $table->string('reservation_code')->unique();
                $table->unsignedBigInteger('warehouse_id')->index();
                $table->unsignedBigInteger('product_id')->index();
                $table->decimal('quantity', 15, 3);
                $table->decimal('reserved_qty', 15, 3)->default(0);
                $table->decimal('fulfilled_qty', 15, 3)->default(0);
                $table->decimal('released_qty', 15, 3)->default(0);
                $table->string('status', 32)->default('RESERVED')->index();
                $table->string('idempotency_key')->nullable()->unique();
                $table->string('payload_hash', 64)->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('whs_stock_reservations') && !Schema::hasColumn('whs_stock_reservations', 'version')) {
            Schema::table('whs_stock_reservations', function (Blueprint $table) {
                $table->unsignedInteger('version')->default(1);
            });
        }

        if (Schema::hasTable('whs_stock_reservations') && !Schema::hasColumn('whs_stock_reservations', 'payload_hash')) {
            Schema::table('whs_stock_reservations', function (Blueprint $table) {
                $table->string('payload_hash', 64)->nullable()->after('idempotency_key');
            });
        }

        if (!Schema::hasTable('whs_stock_dispatches')) {
            Schema::create('whs_stock_dispatches', function (Blueprint $table) {
                $table->id();
                $table->string('dispatch_code')->unique();
                $table->unsignedBigInteger('reservation_id')->nullable()->index();
                $table->unsignedBigInteger('warehouse_id')->index();
                $table->unsignedBigInteger('product_id')->index();
                $table->decimal('quantity', 15, 3);
                $table->string('status', 32)->default('DISPATCHED')->index();
                $table->string('idempotency_key')->nullable()->unique();
                $table->string('payload_hash', 64)->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('whs_stock_dispatches') && !Schema::hasColumn('whs_stock_dispatches', 'payload_hash')) {
            Schema::table('whs_stock_dispatches', function (Blueprint $table) {
                $table->string('payload_hash', 64)->nullable()->after('idempotency_key');
            });
        }

        if (Schema::hasTable('whs_stock_movements') && !Schema::hasColumn('whs_stock_movements', 'dispatch_id')) {
            Schema::table('whs_stock_movements', function (Blueprint $table) {
                $table->unsignedBigInteger('dispatch_id')->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        $allowDestructive = filter_var(env('WHS_ALLOW_DESTRUCTIVE_ROLLBACK', false), FILTER_VALIDATE_BOOLEAN);

        if (!$allowDestructive) {
            $resCount = Schema::hasTable('whs_stock_reservations') ? DB::table('whs_stock_reservations')->count() : 0;
            $dispCount = Schema::hasTable('whs_stock_dispatches') ? DB::table('whs_stock_dispatches')->count() : 0;

            if ($resCount > 0 || $dispCount > 0) {
                throw new \RuntimeException(
                    "Refusing to rollback whs_stock_reservations ({$resCount}) or whs_stock_dispatches ({$dispCount}) with existing data. Set WHS_ALLOW_DESTRUCTIVE_ROLLBACK=true for recovery rollback."
                );
            }
        }

        if (Schema::hasTable('whs_stock_movements')) {
            $driver = Schema::getConnection()->getDriverName();

            if ($driver === 'sqlite') {
                DB::statement('DROP INDEX IF EXISTS "whs_stock_movements_dispatch_id_unique"');
            }

            if (Schema::hasColumn('whs_stock_movements', 'dispatch_id')) {
                Schema::table('whs_stock_movements', function (Blueprint $table) use ($driver) {
                    if ($driver !== 'sqlite') {
                        try {
                            $table->dropUnique('whs_stock_movements_dispatch_id_unique');
                        } catch (\Throwable $e) {
                        }
                    }
                    $table->dropColumn('dispatch_id');
                });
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

        Schema::dropIfExists('whs_stock_dispatches');
        Schema::dropIfExists('whs_stock_reservations');
    }
};