<?php
// WHS-MF-05 / WHS-RQ-CORE-05 / WHS-AC-05. Run on an isolated, migrated test database only.
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Inventory\Returns\{ReturnService, ReturnSource};
use Modules\Inventory\Traceability\TraceabilityService;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\HttpException;

$memory = in_array('--sqlite', $argv, true);
if ($memory) {
    putenv('APP_ENV=testing');
    putenv('CACHE_STORE=array');
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->instance('request', Illuminate\Http\Request::create('http://localhost'));
$app->make(Illuminate\Contracts\Http\Kernel::class)->bootstrap();
if ($app->environment('production')) {
    throw new RuntimeException('Use a local test database.');
}
config(['cache.default' => 'array', 'permission.cache.store' => 'array', 'session.driver' => 'array']);

function expectMf05(bool $ok, string $case): void
{
    if (!$ok) {
        throw new RuntimeException('FAIL '.$case);
    }
    echo "OK $case\n";
}

function deniedMf05(int $code, callable $operation, string $case): void
{
    try {
        $operation();
    } catch (HttpException $error) {
        expectMf05($error->getStatusCode() === $code, $case);
        return;
    }
    throw new RuntimeException('Unexpected success '.$case);
}

if ($memory) {
    config(['database.connections.inv_test' => [
        'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
    ]]);
    DB::setDefaultConnection('inv_test');
    foreach (['2026_12_14_000000_create_users_table', '2026_12_14_000002_create_permission_tables'] as $name) {
        (require database_path("migrations/$name.php"))->up();
    }
    $m1 = require base_path('Modules/Inventory/Database/Migrations/2026_12_23_000001_create_whs_receipts.php');
    $m2 = require base_path('Modules/Inventory/Database/Migrations/2026_12_23_000002_create_whs_receipt_results.php');
    $m3 = require base_path('Modules/Inventory/Database/Migrations/2027_01_01_000001_create_whs_lot_serial_and_returns.php');
    $m1->up();
    $m2->up();
    $m3->up();
    $m3->down();
    foreach (['whs_return_audit_logs', 'whs_return_lines', 'whs_returns', 'whs_traceability_events', 'whs_lot_serial_records'] as $table) {
        expectMf05(!Illuminate\Support\Facades\Schema::hasTable($table), "down $table");
    }
    $m3->up();
}

DB::beginTransaction();
try {
    app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $tag = Str::random(12);
    $make = fn ($name) => User::create(['name' => $name, 'email' => $name.$tag.'@test.invalid', 'password' => Str::random(30)]);
    $keeper = $make('keeper');
    $manager = $make('manager');
    $denied = $make('denied');
    $perm = Permission::findOrCreate('access Inventory', 'web');
    $keeper->givePermissionTo($perm);
    $manager->givePermissionTo($perm);

    $source = new class($manager->getKey()) implements ReturnSource {
        public bool $allowed = true;
        public bool $verified = true;
        public bool $g0Confirmed = false;
        public bool $ledgerReady = false;
        public function __construct(public mixed $managerId) {}

        public function authorize(User $actor, string $module, string $id, string $warehouse, string $location): void
        {
            abort_unless($this->allowed && $warehouse === 'W1' && $location === 'B1', 403);
        }

        public function authorizeApproval(User $actor, string $warehouse, string $location): void
        {
            abort_unless($this->allowed && $actor->getKey() === $this->managerId && $warehouse === 'W1', 403);
        }

        public function authorizeTrace(User $actor, string $warehouse, string $location): void
        {
            abort_unless($this->allowed && $warehouse === 'W1', 403);
        }

        public function lockForReturn(User $actor, array $reference): array
        {
            return [
                'source_verified' => $this->verified,
                'original_order_module' => $this->verified ? ($reference['original_order_module'] ?? 'Sales') : null,
                'original_order_id' => $this->verified ? ($reference['original_order_id'] ?? 'SO-100') : null,
            ];
        }

        public function policyStatus(): array
        {
            return [
                'g0_disposition_confirmed' => $this->g0Confirmed,
                'ledger_ready' => $this->ledgerReady,
            ];
        }

        public function notifyReturnProcessed(User $actor, array $returnSummary): bool
        {
            return true;
        }
    };

    $returnService = new ReturnService($source);
    $traceService = new TraceabilityService($source);

    // Seed original receipt and sold serial SN-1001
    $now = now('UTC');
    $receiptId = (string) Str::uuid();
    $receiptLineId = (string) Str::uuid();
    DB::table('whs_receipts')->insert([
        'id' => $receiptId, 'source_module' => 'Purchase', 'source_id' => 'PO-'.$tag,
        'source_version' => '1', 'warehouse_id' => 'W1', 'location_id' => 'B1',
        'business_key' => 'BK-'.$tag, 'idempotency_key' => 'IK-'.$tag,
        'payload_hash' => str_repeat('a', 64), 'confirmed_by' => (string) $keeper->getKey(),
        'confirmed_at' => $now,
    ]);
    DB::table('whs_receipt_lines')->insert([
        'id' => $receiptLineId, 'receipt_id' => $receiptId, 'source_line_id' => 'L1',
        'sku' => 'SKU-PHONE', 'uom' => 'EA', 'expected_qty' => 1, 'received_qty' => 1,
        'accepted_qty' => 1, 'rejected_qty' => 0, 'lot' => 'LOT-2027', 'serial' => 'SN-1001-'.$tag,
        'expiry' => '2028-12-31', 'reason' => null,
    ]);

    $lsId = (string) Str::uuid();
    DB::table('whs_lot_serial_records')->insert([
        'id' => $lsId, 'sku' => 'SKU-PHONE', 'lot' => 'LOT-2027', 'serial' => 'SN-1001-'.$tag,
        'uom' => 'EA', 'warehouse_id' => 'W1', 'location_id' => 'B1', 'status' => 'issued',
        'available_qty' => 0, 'quarantine_qty' => 0, 'expiry' => '2028-12-31',
        'receipt_line_id' => $receiptLineId, 'version' => 1, 'created_at' => $now, 'updated_at' => $now,
    ]);
    DB::table('whs_traceability_events')->insert([
        [
            'id' => (string) Str::uuid(), 'lot_serial_id' => $lsId, 'event_type' => 'receipt',
            'source_module' => 'Purchase', 'source_id' => 'PO-'.$tag, 'source_line_id' => 'L1',
            'warehouse_id' => 'W1', 'location_id' => 'B1', 'quantity_delta' => 1,
            'stock_bucket' => 'available', 'actor_id' => (string) $keeper->getKey(),
            'reason' => 'PO receipt', 'occurred_at' => $now->copy()->subDays(2),
        ],
        [
            'id' => (string) Str::uuid(), 'lot_serial_id' => $lsId, 'event_type' => 'issue',
            'source_module' => 'Sales', 'source_id' => 'SO-100', 'source_line_id' => 'SL1',
            'warehouse_id' => 'W1', 'location_id' => 'B1', 'quantity_delta' => -1,
            'stock_bucket' => 'external', 'actor_id' => (string) $keeper->getKey(),
            'reason' => 'Sold to customer', 'occurred_at' => $now->copy()->subDay(),
        ],
    ]);

    $retPayload = [
        'source_module' => 'Sales',
        'source_id' => 'RMA-'.$tag,
        'original_order_module' => 'Sales',
        'original_order_id' => 'SO-100',
        'warehouse_id' => 'W1',
        'location_id' => 'B1',
        'business_key' => 'RET-BK-'.$tag,
        'request_id' => 'REQ-1',
        'idempotency_key' => 'RET-IK-'.$tag,
        'lines' => [[
            'source_line_id' => 'RL1',
            'sku' => 'SKU-PHONE',
            'uom' => 'EA',
            'returned_qty' => 1,
            'lot' => 'LOT-2027',
            'serial' => 'SN-1001-'.$tag,
            'expiry' => '2028-12-31',
            'return_reason' => 'Customer changed mind',
            'condition' => 'good',
        ]],
    ];

    // ACL checks
    deniedMf05(403, fn () => $returnService->recordReturn($denied, $retPayload), 'record ACL denied');
    deniedMf05(403, fn () => $returnService->recordReturn($keeper, ['warehouse_id' => 'W2'] + $retPayload), 'warehouse ACL denied');

    // Record return -> enters quarantine, NOT available
    $recorded = $returnService->recordReturn($keeper, $retPayload);
    expectMf05(!$recorded['replayed'] && $recorded['status'] === 'pending_inspection', 'return recorded pending_inspection');
    expectMf05($returnService->canAllocateForIssue('SKU-PHONE', 'W1', 'B1', null, 'SN-1001-'.$tag) === 0, 'WHS-AC-05 quarantine not allocatable');

    // Idempotent replay
    $replayed = $returnService->recordReturn($keeper, ['request_id' => 'REQ-2'] + $retPayload);
    expectMf05($replayed['replayed'] && $replayed['return_id'] === $recorded['return_id'], 'return replay');
    deniedMf05(409, fn () => $returnService->recordReturn($keeper, ['lines' => [['returned_qty' => 2] + $retPayload['lines'][0]]] + $retPayload), 'return key conflict');

    // Traceability from sold serial -> receipt + issue + return
    $trace = $traceService->trace($keeper, ['serial' => 'SN-1001-'.$tag]);
    expectMf05($trace['count'] === 1, 'trace found 1 serial');
    expectMf05($trace['traces'][0]['origin_receipt']['source_id'] === 'PO-'.$tag, 'trace links back to receipt');
    expectMf05(count($trace['traces'][0]['events']) === 3, 'trace has receipt, issue, return_received');
    expectMf05(count($trace['traces'][0]['returns']) === 1, 'trace links to return');

    // Approval ACL & version checks
    $approvePayload = [
        'version' => 1,
        'request_id' => 'APP-1',
        'idempotency_key' => 'APP-IK-'.$tag,
        'dispositions' => [[
            'source_line_id' => 'RL1',
            'disposition' => 'restock',
            'reason' => 'Inspected good',
        ]],
    ];
    deniedMf05(403, fn () => $returnService->approveDisposition($keeper, $recorded['return_id'], $approvePayload), 'keeper cannot approve');
    deniedMf05(409, fn () => $returnService->approveDisposition($manager, $recorded['return_id'], ['version' => 99] + $approvePayload), 'stale version rejected');

    // While G0/ledger is pending, restock stays pending_ledger and available_qty remains 0
    $pendingLedger = $returnService->approveDisposition($manager, $recorded['return_id'], $approvePayload);
    expectMf05(
        !$pendingLedger['replayed'] && $pendingLedger['status'] === 'pending_ledger' && $pendingLedger['ledger_status'] === 'pending',
        'restock kept pending_ledger when G0/ledger pending'
    );
    expectMf05($returnService->canAllocateForIssue('SKU-PHONE', 'W1', 'B1', null, 'SN-1001-'.$tag) === 0, 'pending_ledger item not allocatable');

    // When G0 disposition policy & ledger are confirmed, restock posts to available
    $source->g0Confirmed = true;
    $source->ledgerReady = true;
    $ret2 = $returnService->recordReturn($keeper, [
        'source_id' => 'RMA-OK-'.$tag,
        'business_key' => 'RET-OK-'.$tag,
        'idempotency_key' => 'IK-OK-'.$tag,
        'lines' => [[
            'source_line_id' => 'RL1', 'sku' => 'SKU-OK', 'uom' => 'EA', 'returned_qty' => 1,
            'lot' => 'LOT-OK', 'serial' => 'SN-OK-'.$tag, 'expiry' => '2028-12-31',
            'return_reason' => 'Wrong size', 'condition' => 'good',
        ]],
    ] + $retPayload);
    $approved = $returnService->approveDisposition($manager, $ret2['return_id'], [
        'idempotency_key' => 'APP-OK-'.$tag,
    ] + $approvePayload);
    expectMf05(!$approved['replayed'] && $approved['status'] === 'approved' && $approved['ledger_status'] === 'posted', 'restock approved when G0/ledger ready');
    expectMf05($returnService->canAllocateForIssue('SKU-OK', 'W1', 'B1', null, 'SN-OK-'.$tag) === 1, 'restocked item now allocatable');

    // Unverified source + defective/expired cannot be restocked
    $source->verified = false;
    $unverifiedRet = $returnService->recordReturn($keeper, [
        'source_id' => 'RMA-UNV-'.$tag,
        'business_key' => 'RET-UNV-'.$tag,
        'idempotency_key' => 'IK-UNV-'.$tag,
        'lines' => [[
            'source_line_id' => 'RL1', 'sku' => 'SKU-EXP', 'uom' => 'EA', 'returned_qty' => 2,
            'lot' => 'LOT-OLD', 'serial' => null, 'expiry' => '2020-01-01',
            'return_reason' => 'Unknown origin', 'condition' => 'good',
        ]],
    ] + $retPayload);
    deniedMf05(422, fn () => $returnService->approveDisposition($manager, $unverifiedRet['return_id'], $approvePayload), 'unverified cannot restock');

    $quarantineApproved = $returnService->approveDisposition($manager, $unverifiedRet['return_id'], [
        'idempotency_key' => 'APP-UNV-'.$tag,
        'dispositions' => [[
            'source_line_id' => 'RL1', 'disposition' => 'quarantine', 'reason' => 'Hold in quarantine',
        ]],
    ] + $approvePayload);
    expectMf05($quarantineApproved['status'] === 'approved', 'unverified held in quarantine');
    expectMf05($returnService->canAllocateForIssue('SKU-EXP', 'W1', 'B1', 'LOT-OLD') === 0, 'WHS-AC-05 quarantined lot cannot be allocated');

    if ($memory) {
        try {
            $m3->down();
            throw new RuntimeException('Unsafe MF-05 rollback');
        } catch (RuntimeException $e) {
            expectMf05(str_starts_with($e->getMessage(), 'Stop recovery:'), 'protect MF-05 ledger');
        }
    }
} finally {
    DB::rollBack();
}
echo "MF-05 verification script completed.\n";
