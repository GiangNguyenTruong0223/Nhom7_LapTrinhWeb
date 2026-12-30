<?php

use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Database\Migrations\Migration;

// Offline migration. Stop all writers (including queues) and back up before running.
// MySQL DDL commits implicitly. Never drop a table left by an interrupted swap.
return new class extends Migration {
    private const LIVE = 'whs_stock_movements';
    private const NEXT = 'whs_movement_stage';
    private const PREV = 'whs_movement_previous';
    private const OPS = 'whs_stock_operations';

    public function up(): void
    {
        $this->migrateLedger(true);
    }

    public function down(): void
    {
        $this->migrateLedger(false);
    }

    private function migrateLedger(bool $up): void
    {
        $driver = DB::getDriverName();
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Review ledger DDL for this driver first.');
        }
        if ($driver === 'mysql') {
            $version = DB::selectOne('SELECT VERSION() AS v')->v;
            if (str_contains($version, 'MariaDB') || version_compare($version, '8.0.16', '<')) {
                throw new RuntimeException('Ledger requires MySQL 8.0.16+ CHECK constraints.');
            }
        }
        if (Schema::hasTable(self::NEXT) || Schema::hasTable(self::PREV)
            || Schema::hasTable(self::OPS) === $up || Schema::hasColumn(self::LIVE, 'operation_id') === $up) {
            throw new RuntimeException('Unexpected ledger state. Inspect staging and backup before recovery.');
        }
        $work = function () use ($up, $driver) {
            $this->preflight($up);
            $suffix = '';
            if ($driver === 'mysql') {
                $collation = DB::table('information_schema.COLUMNS')
                    ->whereRaw('TABLE_SCHEMA=DATABASE()')->where('TABLE_NAME', 'whs_receipt_lines')
                    ->where('COLUMN_NAME', 'id')->value('COLLATION_NAME');
                if (!is_string($collation) || !preg_match('/^utf8mb4_[a-z0-9_]+$/iD', $collation)) {
                    throw new RuntimeException('Review receipt FK collation before upgrade.');
                }
                $suffix = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE='.$collation;
            }
            if ($up) {
                $this->buildShared($suffix);
            } else {
                DB::statement('CREATE TABLE whs_movement_stage (
                    id CHAR(36) PRIMARY KEY NOT NULL,
                    receipt_line_id CHAR(36) NOT NULL UNIQUE,
                    quantity_delta BIGINT NOT NULL, posted_at DATETIME NOT NULL,
                    FOREIGN KEY(receipt_line_id) REFERENCES whs_receipt_lines(id)
                )'.$suffix);
                DB::statement('INSERT INTO whs_movement_stage
                    SELECT id,receipt_line_id,quantity_delta,posted_at FROM whs_stock_movements');
            }
            if (DB::table(self::LIVE)->count() !== DB::table(self::NEXT)->count()
                || DB::selectOne('SELECT m.id FROM whs_stock_movements m
                    LEFT JOIN whs_movement_stage s ON s.id=m.id
                    WHERE s.id IS NULL OR s.receipt_line_id<>m.receipt_line_id
                       OR s.quantity_delta<>m.quantity_delta OR s.posted_at<>m.posted_at LIMIT 1')) {
                throw new RuntimeException('Copy verification failed. Original ledger remains active.');
            }
            if ($driver === 'mysql') {
                DB::statement('RENAME TABLE whs_stock_movements TO whs_movement_previous,
                    whs_movement_stage TO whs_stock_movements');
            } else {
                Schema::rename(self::LIVE, self::PREV);
                Schema::rename(self::NEXT, self::LIVE);
            }
            Schema::drop(self::PREV);
            if (!$up) Schema::drop(self::OPS);
        };
        if ($driver === 'sqlite') DB::transaction($work);
        else $work();
    }

    private function preflight(bool $up): void
    {
        // Never silently discard extra columns introduced by another module.
        $expected = ['id','receipt_line_id','quantity_delta','posted_at'];
        if (!$up) {
            $expected = array_merge($expected, ['operation_id','source_type','source_line_id',
                'movement_type','sku','uom','warehouse_id','location_id','stock_bucket']);
            $this->requireColumns(self::OPS, ['operation_id','source_type','source_id','idempotency_key','payload_hash']);
        }
        $this->requireColumns(self::LIVE, $expected);
        if (DB::getDriverName() === 'mysql' && (
            DB::table('information_schema.KEY_COLUMN_USAGE')->whereRaw('REFERENCED_TABLE_SCHEMA=DATABASE()')
                ->where('REFERENCED_TABLE_NAME',self::LIVE)->exists()
            || DB::table('information_schema.TRIGGERS')->whereRaw('EVENT_OBJECT_SCHEMA=DATABASE()')
                ->where('EVENT_OBJECT_TABLE',self::LIVE)->exists()
        )) throw new RuntimeException('Review ledger dependencies before swapping tables.');
        if (!$up) {
            // Only the canonical receipt projection can be reconstructed by INV-02.
            if (DB::table(self::OPS)->where('source_type','<>','receipt')->exists()
                || DB::table(self::LIVE)->whereNull('receipt_line_id')->exists()
                || DB::table(self::OPS)->count() !== DB::table('whs_receipts')->count()
                || DB::selectOne("SELECT o.operation_id FROM whs_stock_operations o
                    LEFT JOIN whs_receipts r ON r.id=o.operation_id
                    WHERE r.id IS NULL OR o.source_id<>r.id OR o.payload_hash<>r.payload_hash
                       OR o.idempotency_key<>r.idempotency_key LIMIT 1")
                || DB::selectOne("SELECT m.id FROM whs_stock_movements m
                    JOIN whs_receipt_lines l ON l.id=m.receipt_line_id
                    JOIN whs_receipts r ON r.id=l.receipt_id
                    WHERE m.operation_id<>r.id OR m.source_line_id<>l.id OR m.movement_type<>'receipt_in'
                       OR m.sku<>l.sku OR m.uom<>l.uom OR m.warehouse_id<>r.warehouse_id
                       OR m.location_id<>r.location_id LIMIT 1")) {
                throw new RuntimeException('Stop recovery: ledger contains non-reconstructible data.');
            }
        }
        if (DB::selectOne('SELECT l.id FROM whs_receipt_lines l
                LEFT JOIN whs_receipts r ON r.id=l.receipt_id
                LEFT JOIN whs_stock_movements m ON m.receipt_line_id=l.id
                WHERE r.id IS NULL OR l.accepted_qty<0 OR (l.accepted_qty=0 AND m.id IS NOT NULL)
                   OR (l.accepted_qty>0 AND (m.id IS NULL OR m.quantity_delta<>l.accepted_qty)) LIMIT 1')
            || DB::selectOne('SELECT m.id FROM whs_stock_movements m
                LEFT JOIN whs_receipt_lines l ON l.id=m.receipt_line_id WHERE l.id IS NULL LIMIT 1')) {
            throw new RuntimeException('Reconcile receipt movements before migration.');
        }
    }

    private function requireColumns(string $table, array $expected): void
    {
        $actual = Schema::getColumnListing($table);
        sort($actual);
        sort($expected);
        if ($actual !== $expected) throw new RuntimeException('Review unexpected columns on '.$table);
    }

    private function buildShared(string $suffix): void
    {
        DB::statement("CREATE TABLE whs_stock_operations (
            operation_id CHAR(36) NOT NULL PRIMARY KEY,
            source_type VARCHAR(24) NOT NULL,
            source_id VARCHAR(100) NOT NULL,
            idempotency_key VARCHAR(160) NOT NULL,
            payload_hash CHAR(64) NOT NULL,
            CHECK (source_type IN ('receipt','transfer','adjustment')),
            UNIQUE(source_type,idempotency_key),
            UNIQUE(operation_id,source_type)
        )".$suffix);
        DB::statement('CREATE INDEX whs_ops_doc ON whs_stock_operations(source_type,source_id)');
        DB::statement("INSERT INTO whs_stock_operations
            SELECT id,'receipt',id,idempotency_key,payload_hash FROM whs_receipts");
        DB::statement("CREATE TABLE whs_movement_stage (
            id CHAR(36) NOT NULL PRIMARY KEY,
            receipt_line_id CHAR(36) NULL UNIQUE,
            operation_id CHAR(36) NOT NULL,
            source_type VARCHAR(24) NOT NULL,
            source_line_id VARCHAR(100) NOT NULL,
            movement_type VARCHAR(32) NOT NULL,
            sku VARCHAR(100) NOT NULL, uom VARCHAR(32) NOT NULL,
            warehouse_id VARCHAR(100) NULL, location_id VARCHAR(100) NULL,
            stock_bucket VARCHAR(16) NOT NULL,
            quantity_delta BIGINT NOT NULL, posted_at DATETIME NOT NULL,
            FOREIGN KEY(receipt_line_id) REFERENCES whs_receipt_lines(id),
            FOREIGN KEY(operation_id,source_type) REFERENCES whs_stock_operations(operation_id,source_type),
            UNIQUE(operation_id,source_line_id,movement_type),
            CHECK (quantity_delta<>0 AND quantity_delta=CAST(quantity_delta AS SIGNED)),
            CHECK ((stock_bucket='on_hand' AND warehouse_id IS NOT NULL AND location_id IS NOT NULL)
                OR (stock_bucket='in_transit' AND warehouse_id IS NULL AND location_id IS NULL)),
            CHECK (
                (source_type='receipt' AND receipt_line_id IS NOT NULL AND source_line_id=receipt_line_id
                    AND movement_type='receipt_in' AND stock_bucket='on_hand' AND quantity_delta>0)
                OR (source_type='adjustment' AND receipt_line_id IS NULL
                    AND movement_type='adjustment' AND stock_bucket='on_hand')
                OR (source_type='transfer' AND receipt_line_id IS NULL AND (
                    (movement_type='dispatch_out' AND stock_bucket='on_hand' AND quantity_delta<0)
                    OR (movement_type='transit_in' AND stock_bucket='in_transit' AND quantity_delta>0)
                    OR (movement_type='transit_out' AND stock_bucket='in_transit' AND quantity_delta<0)
                    OR (movement_type='receive_in' AND stock_bucket='on_hand' AND quantity_delta>0)
                )))
        )".$suffix);
        DB::statement('CREATE INDEX whs_stock_by_place ON whs_movement_stage
            (stock_bucket,warehouse_id,location_id,sku,uom)');
        DB::statement("INSERT INTO whs_movement_stage
            (id,receipt_line_id,operation_id,source_type,source_line_id,movement_type,sku,uom,
             warehouse_id,location_id,stock_bucket,quantity_delta,posted_at)
            SELECT m.id,l.id,r.id,'receipt',l.id,'receipt_in',l.sku,l.uom,
                r.warehouse_id,r.location_id,'on_hand',m.quantity_delta,m.posted_at
            FROM whs_stock_movements m
            JOIN whs_receipt_lines l ON l.id=m.receipt_line_id
            JOIN whs_receipts r ON r.id=l.receipt_id");
    }
};
