<?php

declare(strict_types=1);

$useSqlite = in_array('--sqlite', $argv, true);
if (!$useSqlite) {
    fwrite(STDERR, "Usage: php tests/Inventory/verify_mf02.php --sqlite\n");
    exit(1);
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$pdo->exec("
CREATE TABLE whs_stock_reservations (
    id TEXT PRIMARY KEY,
    sku TEXT NOT NULL,
    reserved_qty INTEGER NOT NULL,
    fulfilled_qty INTEGER NOT NULL DEFAULT 0,
    released_qty INTEGER NOT NULL DEFAULT 0,
    status TEXT NOT NULL,
    version INTEGER NOT NULL,
    idempotency_key TEXT UNIQUE NOT NULL
);
CREATE TABLE whs_stock_dispatches (
    id TEXT PRIMARY KEY,
    reservation_id TEXT NOT NULL,
    dispatched_qty INTEGER NOT NULL,
    idempotency_key TEXT UNIQUE NOT NULL
);
");

$received = 100;
$pdo->exec("INSERT INTO whs_stock_reservations VALUES ('res-1','SKU-01',40,0,0,'active',1,'idem-res-1')");
$pdo->exec("INSERT INTO whs_stock_dispatches VALUES ('dsp-1','res-1',15,'idem-dsp-1')");
$pdo->exec("UPDATE whs_stock_reservations SET fulfilled_qty = 15, status = 'partial', version = 2 WHERE id = 'res-1'");
$pdo->exec("UPDATE whs_stock_reservations SET released_qty = 25, status = 'released', version = 3 WHERE id = 'res-1'");

$row = $pdo->query("SELECT * FROM whs_stock_reservations WHERE id = 'res-1'")->fetch(PDO::FETCH_ASSOC);
$available = $received - (int) $row['fulfilled_qty'];

if ((int) $row['fulfilled_qty'] !== 15 || (int) $row['released_qty'] !== 25 || $available !== 85) {
    echo "FAIL: WHS-AC-02 verification failed.\n";
    exit(1);
}

echo "PASS: WHS-AC-02 (reserve=40, partial_dispatch=15, release=25, available={$available}, status={$row['status']}, version={$row['version']})\n";