<?php

declare(strict_types=1);

use Modules\Inventory\Services\ReservationDispatchService;

$useSqlite = in_array('--sqlite', $argv, true);
if (!$useSqlite) {
    fwrite(STDERR, "Usage: php tests/Inventory/verify_mf02.php --sqlite\n");
    exit(1);
}

$repoRoot = dirname(__DIR__, 2);
$autoload = $repoRoot . '/vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}

if (!class_exists(\Illuminate\Support\Facades\DB::class)) {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $pdo->exec("
        CREATE TABLE whs_receipts (id TEXT PRIMARY KEY, warehouse_id TEXT NOT NULL, location_id TEXT NOT NULL);
        CREATE TABLE whs_receipt_lines (id TEXT PRIMARY KEY, receipt_id TEXT NOT NULL, sku TEXT NOT NULL);
        CREATE TABLE whs_stock_movements (
            id TEXT PRIMARY KEY,
            receipt_line_id TEXT NULL,
            dispatch_id TEXT NULL,
            quantity_delta INTEGER NOT NULL,
            created_at TEXT NULL
        );
        CREATE TABLE whs_stock_reservations (
            id TEXT PRIMARY KEY,
            source_module TEXT NOT NULL,
            source_id TEXT NOT NULL,
            warehouse_id TEXT NOT NULL,
            location_id TEXT NOT NULL,
            sku TEXT NOT NULL,
            uom TEXT NOT NULL,
            reserved_qty INTEGER NOT NULL,
            fulfilled_qty INTEGER NOT NULL DEFAULT 0,
            released_qty INTEGER NOT NULL DEFAULT 0,
            status TEXT NOT NULL,
            version INTEGER NOT NULL,
            idempotency_key TEXT UNIQUE NOT NULL,
            payload_hash TEXT NOT NULL,
            created_by TEXT NOT NULL,
            reserved_at TEXT NOT NULL
        );
        CREATE TABLE whs_stock_dispatches (
            id TEXT PRIMARY KEY,
            reservation_id TEXT NOT NULL,
            dispatched_qty INTEGER NOT NULL,
            idempotency_key TEXT UNIQUE NOT NULL,
            payload_hash TEXT NOT NULL,
            dispatched_by TEXT NOT NULL,
            dispatched_at TEXT NOT NULL
        );
    ");

    $pdo->exec("INSERT INTO whs_receipts VALUES ('rcp-1', 'WH-01', 'LOC-A1')");
    $pdo->exec("INSERT INTO whs_receipt_lines VALUES ('rl-1', 'rcp-1', 'SKU-01')");
    $pdo->exec("INSERT INTO whs_stock_movements VALUES ('mv-1', 'rl-1', NULL, 100, '2026-12-26 00:00:00')");

    $GLOBALS['__mf02_pdo'] = $pdo;
    $GLOBALS['__mf02_in_tx'] = false;

    class __Mf02Dummy {}

    eval(<<<'PHP'
namespace {
    if (!function_exists('now')) {
        function now() {
            return new class {
                public function toDateTimeString(): string {
                    return '2026-12-27 00:00:00';
                }
            };
        }
    }
}

namespace Illuminate\Support {
    abstract class Str {
        public static function uuid(): string {
            $data = random_bytes(16);
            $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
            $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
            return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
        }
    }
}

namespace Illuminate\Support\Facades {
    use PDO;

    class Schema {
        public static function hasColumn(string $table, string $column): bool {
            $pdo = $GLOBALS['__mf02_pdo'];
            $stmt = $pdo->query("PRAGMA table_info({$table})");
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
                if (($col['name'] ?? '') === $column) {
                    return true;
                }
            }
            return false;
        }
    }

    class DB {
        public static function transaction(callable $callback) {
            $pdo = $GLOBALS['__mf02_pdo'];
            $started = false;
            if (!$GLOBALS['__mf02_in_tx']) {
                $pdo->beginTransaction();
                $GLOBALS['__mf02_in_tx'] = true;
                $started = true;
            }
            try {
                $result = $callback();
                if ($started && $pdo->inTransaction()) {
                    $pdo->commit();
                    $GLOBALS['__mf02_in_tx'] = false;
                }
                return $result;
            } catch (\Throwable $e) {
                if ($started && $pdo->inTransaction()) {
                    $pdo->rollBack();
                    $GLOBALS['__mf02_in_tx'] = false;
                }
                throw $e;
            }
        }

        public static function table(string $table): Mf02QueryBuilder {
            return new Mf02QueryBuilder($table, $GLOBALS['__mf02_pdo']);
        }
    }

    class Mf02QueryBuilder {
        private string $table;
        private PDO $pdo;
        private ?string $alias = null;
        private array $joins = [];
        private array $wheres = [];
        private array $whereIns = [];
        private array $orders = [];
        private ?string $selectRaw = null;

        public function __construct(string $table, PDO $pdo) {
            $parts = preg_split('/\s+as\s+/i', trim($table));
            $this->table = $parts[0];
            $this->alias = $parts[1] ?? null;
            $this->pdo = $pdo;
        }

        public function join(string $table, string $first, string $op, string $second): self {
            $this->joins[] = "JOIN {$table} ON {$first} {$op} {$second}";
            return $this;
        }

        public function where(string $col, $val): self {
            $this->wheres[] = [$col, '=', $val];
            return $this;
        }

        public function whereIn(string $col, array $values): self {
            $this->whereIns[] = [$col, $values];
            return $this;
        }

        public function select(string $col): self {
            $this->selectRaw = $col;
            return $this;
        }

        public function selectRaw(string $expr): self {
            $this->selectRaw = $expr;
            return $this;
        }

        public function orderBy(string $col, string $dir = 'asc'): self {
            $this->orders[] = "{$col} " . strtoupper($dir);
            return $this;
        }

        public function lockForUpdate(): self {
            return $this;
        }

        private function buildWhere(array &$params): string {
            $clauses = [];
            foreach ($this->wheres as [$col, $op, $val]) {
                $ph = ':w' . count($params);
                $clauses[] = "{$col} {$op} {$ph}";
                $params[$ph] = $val;
            }
            foreach ($this->whereIns as [$col, $vals]) {
                if ($vals === []) {
                    $clauses[] = '1 = 0';
                    continue;
                }
                $phs = [];
                foreach ($vals as $v) {
                    $ph = ':wi' . count($params);
                    $phs[] = $ph;
                    $params[$ph] = $v;
                }
                $clauses[] = "{$col} IN (" . implode(', ', $phs) . ')';
            }
            return $clauses ? ' WHERE ' . implode(' AND ', $clauses) : '';
        }

        public function first() {
            $params = [];
            $from = $this->alias ? "{$this->table} AS {$this->alias}" : $this->table;
            $sql = "SELECT * FROM {$from} " . implode(' ', $this->joins) . $this->buildWhere($params) . ' LIMIT 1';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $row = $stmt->fetch(PDO::FETCH_OBJ);
            return $row ?: null;
        }

        public function get(): array {
            $params = [];
            $from = $this->alias ? "{$this->table} AS {$this->alias}" : $this->table;
            $sql = "SELECT " . ($this->selectRaw ?? '*') . " FROM {$from} " . implode(' ', $this->joins) . $this->buildWhere($params);
            if ($this->orders) {
                $sql .= ' ORDER BY ' . implode(', ', $this->orders);
            }
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_OBJ);
        }

        public function sum(string $col) {
            $params = [];
            $from = $this->alias ? "{$this->table} AS {$this->alias}" : $this->table;
            $sql = "SELECT COALESCE(SUM({$col}), 0) AS s FROM {$from} " . implode(' ', $this->joins) . $this->buildWhere($params);
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchColumn();
        }

        public function value(string $col) {
            $params = [];
            $from = $this->alias ? "{$this->table} AS {$this->alias}" : $this->table;
            $sql = "SELECT {$this->selectRaw} FROM {$from} " . implode(' ', $this->joins) . $this->buildWhere($params) . ' LIMIT 1';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchColumn();
        }

        public function insert(array $record): bool {
            $cols = array_keys($record);
            $phs = array_map(fn($c) => ':' . $c, $cols);
            $sql = "INSERT INTO {$this->table} (" . implode(', ', $cols) . ') VALUES (' . implode(', ', $phs) . ')';
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute($record);
        }

        public function update(array $data): int {
            $params = [];
            $sets = [];
            foreach ($data as $k => $v) {
                $ph = ':u' . count($params);
                $sets[] = "{$k} = {$ph}";
                $params[$ph] = $v;
            }
            $sql = "UPDATE {$this->table} SET " . implode(', ', $sets) . $this->buildWhere($params);
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->rowCount();
        }
    }
}
PHP);
}

require_once $repoRoot . '/Modules/Inventory/Services/ReservationDispatchService.php';

$service = new ReservationDispatchService();
$allowAll = static fn(string $action, string $actor): bool => true;
$denyAll = static fn(string $action, string $actor): bool => false;

$payload = [
    'source_module' => 'sales',
    'source_id' => 'SO-01',
    'warehouse_id' => 'WH-01',
    'location_id' => 'LOC-A1',
    'sku' => 'SKU-01',
    'uom' => 'EA',
    'qty' => 40,
    'idempotency_key' => 'idem-res-1',
    'created_by' => 'staff-1',
];

$res = $service->reserve($payload, $allowAll);
$resReplay = $service->reserve($payload, $allowAll);
if ($res['id'] !== $resReplay['id']) {
    fwrite(STDERR, "FAIL: reserve idempotency mismatch\n");
    exit(1);
}

$dsp = $service->dispatch($res['id'], 15, 1, 'idem-dsp-1', 'staff-1', $allowAll);
$dspReplay = $service->dispatch($res['id'], 15, 1, 'idem-dsp-1', 'staff-1', $allowAll);
if ($dsp['id'] !== $dspReplay['id']) {
    fwrite(STDERR, "FAIL: dispatch idempotency mismatch\n");
    exit(1);
}

$service->release($res['id'], 25, 2, 'staff-1', $allowAll);

$denied = false;
try {
    $service->dispatch($res['id'], 1, 3, 'idem-dsp-denied', 'guest', $denyAll);
} catch (RuntimeException $e) {
    $denied = true;
}
if (!$denied) {
    fwrite(STDERR, "FAIL: unauthorized dispatch should fail\n");
    exit(1);
}

$invalid = false;
try {
    $service->reserve(array_merge($payload, ['qty' => -5, 'idempotency_key' => 'idem-bad']), $allowAll);
} catch (InvalidArgumentException $e) {
    $invalid = true;
}
if (!$invalid) {
    fwrite(STDERR, "FAIL: invalid qty should fail\n");
    exit(1);
}

$available = $service->availableQty('WH-01', 'LOC-A1', 'SKU-01');
$row = $GLOBALS['__mf02_pdo']
    ->query("SELECT * FROM whs_stock_reservations WHERE id = '{$res['id']}'")
    ->fetch(PDO::FETCH_ASSOC);
$ledgerCount = (int) $GLOBALS['__mf02_pdo']
    ->query("SELECT COUNT(*) FROM whs_stock_movements WHERE dispatch_id = '{$dsp['id']}' AND quantity_delta = -15")
    ->fetchColumn();

if (
    (int) $row['fulfilled_qty'] !== 15 ||
    (int) $row['released_qty'] !== 25 ||
    (int) $row['version'] !== 3 ||
    $row['status'] !== 'released' ||
    $available !== 85 ||
    $ledgerCount !== 1
) {
    fwrite(STDERR, "FAIL: WHS-AC-02 service verification failed.\n");
    exit(1);
}

echo "PASS: WHS-AC-02 via ReservationDispatchService (reserve=40, partial_dispatch=15, release=25, available={$available}, status={$row['status']}, version={$row['version']}, ledger_rows={$ledgerCount})\n";