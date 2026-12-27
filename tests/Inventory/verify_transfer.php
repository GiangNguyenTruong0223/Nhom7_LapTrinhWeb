<?php
// WHS-MF-03 / WHS-AC-03. Run on an isolated, migrated test database only.
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Inventory\Transfers\{TransferService, TransferSource};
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

function expectTransfer(bool $ok, string $case): void
{
    if (!$ok) {
        throw new RuntimeException('FAIL '.$case);
    }
    echo "OK $case\n";
}

function deniedTransfer(int $code, callable $operation, string $case): void
{
    try {
        $operation();
    } catch (HttpException $error) {
        expectTransfer($error->getStatusCode() === $code, $case);
        return;
    }
    throw new RuntimeException('Unexpected success '.$case);
}

if ($memory) {
    config(['database.connections.inv_xfer_test' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'foreign_key_constraints' => true,
    ]]);
    DB::setDefaultConnection('inv_xfer_test');
    foreach (['2026_12_14_000000_create_users_table', '2026_12_14_000002_create_permission_tables'] as $name) {
        (require database_path("migrations/$name.php"))->up();
    }
    $migration = require base_path('Modules/Inventory/Database/Migrations/2026_12_25_000001_create_whs_transfers.php');
    $migration->up();
    $migration->down();
    foreach (['whs_transfers', 'whs_transfer_lines', 'whs_transfer_movements'] as $table) {
        expectTransfer(!Schema::hasTable($table), "down $table");
    }
    $migration->up();
    $actions = require base_path('Modules/Inventory/Database/Migrations/2026_12_26_000001_create_whs_transfer_actions.php');
    $actions->up();
    $actions->down();
    expectTransfer(!Schema::hasTable('whs_transfer_actions'), 'down whs_transfer_actions');
    $actions->up();
} else {
    $migration = require base_path('Modules/Inventory/Database/Migrations/2026_12_25_000001_create_whs_transfers.php');
    $actions = require base_path('Modules/Inventory/Database/Migrations/2026_12_26_000001_create_whs_transfer_actions.php');
}

DB::beginTransaction();
try {
    app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $tag = Str::random(10);
    $make = fn(string $name) => User::create([
        'name' => $name,
        'email' => $name.$tag.'@test.invalid',
        'password' => Str::random(30),
    ]);
    $actor = $make('transfer_user');
    $deniedActor = $make('denied_user');
    $actor->givePermissionTo(Permission::findOrCreate('access Inventory', 'web'));

    // Sổ tồn giả lập trong test để đối soát source + in_transit + dest (không sửa balance trực tiếp ngoài service)
    $buckets = [
        'W1:B1:SKU-A' => 20.0,
        'IN_TRANSIT' => 0.0,
        'W2:B2:SKU-A' => 5.0,
    ];
    $failOnApply = false;
    $allowDestAuth = true;

    $source = new class($buckets, $failOnApply, $allowDestAuth) implements TransferSource {
        public function __construct(
            public array &$buckets,
            public bool &$failOnApply,
            public bool &$allowDestAuth
        ) {}

        public function authorizeLeg(User $actor, string $leg, string $warehouseId, string $locationId): void
        {
            if ($leg === 'destination' && !$this->allowDestAuth) {
                abort(403, 'Missing destination leg permission');
            }
        }

        public function transferKeys(User $actor, string $transferRef, string $eventId): ?array
        {
            return $eventId === 'EVT-1'
                ? ['business_key' => 'BK-'.$transferRef, 'idempotency_key' => 'IK-'.$transferRef]
                : null;
        }

        public function lockAndVerifyDispatch(User $actor, array $transfer, array $lines): void
        {
            foreach ($lines as $line) {
                $key = $transfer['source_warehouse_id'].':'.$transfer['source_location_id'].':'.$line['sku_id'];
                if (($this->buckets[$key] ?? 0.0) < (float) $line['qty']) {
                    throw new HttpException(409, 'Insufficient available stock');
                }
            }
        }

        public function applyMovement(
            string $transferId,
            string $leg,
            string $warehouseId,
            string $locationId,
            string $skuId,
            string $qtyDelta,
            string $idempotencyKey,
            string $actorId,
            ?string $referenceMovementId = null
        ): string {
            if ($this->failOnApply) {
                throw new RuntimeException('Simulated ledger failure');
            }
            $bucketKey = $warehouseId === 'IN_TRANSIT'
                ? 'IN_TRANSIT'
                : $warehouseId.':'.$locationId.':'.$skuId;
            $this->buckets[$bucketKey] = ($this->buckets[$bucketKey] ?? 0.0) + (float) $qtyDelta;
            return 'MOV-'.Str::ulid();
        }
    };

    $service = new TransferService($source);

    // 1. Sai quyền ở một đầu -> bị từ chối
    $allowDestAuth = false;
    deniedTransfer(403, fn() => $service->dispatch($actor, [
        'transfer_ref' => 'TRF-DENY-'.$tag,
        'source_warehouse_id' => 'W1',
        'source_location_id' => 'B1',
        'dest_warehouse_id' => 'W2',
        'dest_location_id' => 'B2',
        'business_key' => 'BK-DENY-'.$tag,
        'idempotency_key' => 'IK-DENY-'.$tag,
        'lines' => [['sku_id' => 'SKU-A', 'uom' => 'EA', 'qty' => 5]],
    ]), 'deny missing destination permission');
    $allowDestAuth = true;

    // 2. G0 chưa cấu hình (serial/lot/UoM conversion) -> từ chối an toàn
    deniedTransfer(409, fn() => $service->dispatch($actor, [
        'transfer_ref' => 'TRF-G0-'.$tag,
        'source_warehouse_id' => 'W1',
        'source_location_id' => 'B1',
        'dest_warehouse_id' => 'W2',
        'dest_location_id' => 'B2',
        'business_key' => 'BK-G0-'.$tag,
        'idempotency_key' => 'IK-G0-'.$tag,
        'lines' => [['sku_id' => 'SKU-A', 'uom' => 'EA', 'qty' => 2, 'serial_no' => 'S-01']],
    ]), 'reject unverified G0 tracking');

    // 3. Xuất chuyển -> in-transit (tổng sở hữu 25 giữ nguyên: 10 + 10 + 5)
    $beforeTotal = array_sum($buckets);
    $dispatch = $service->dispatch($actor, [
        'transfer_ref' => 'TRF-1-'.$tag,
        'source_warehouse_id' => 'W1',
        'source_location_id' => 'B1',
        'dest_warehouse_id' => 'W2',
        'dest_location_id' => 'B2',
        'business_key' => 'BK-1-'.$tag,
        'idempotency_key' => 'IK-1-'.$tag,
        'lines' => [['sku_id' => 'SKU-A', 'uom' => 'EA', 'qty' => 10]],
    ]);
    expectTransfer($dispatch['status'] === 'in_transit', 'dispatch in_transit');
    expectTransfer($buckets['W1:B1:SKU-A'] === 10.0 && $buckets['IN_TRANSIT'] === 10.0 && $buckets['W2:B2:SKU-A'] === 5.0, 'in-transit isolation');
    expectTransfer(array_sum($buckets) === $beforeTotal, 'ownership preserved on dispatch');

    // 4. Retry cùng khóa -> replay, không tạo thêm movement
    $movCountAfterDispatch = DB::table('whs_transfer_movements')->count();
    $replay = $service->dispatch($actor, [
        'transfer_ref' => 'TRF-1-'.$tag,
        'source_warehouse_id' => 'W1',
        'source_location_id' => 'B1',
        'dest_warehouse_id' => 'W2',
        'dest_location_id' => 'B2',
        'business_key' => 'BK-1-'.$tag,
        'idempotency_key' => 'IK-1-'.$tag,
        'lines' => [['sku_id' => 'SKU-A', 'uom' => 'EA', 'qty' => 10]],
    ]);
    expectTransfer($replay['replayed'] === true && $replay['transfer_id'] === $dispatch['transfer_id'], 'idempotent replay');
    expectTransfer(DB::table('whs_transfer_movements')->count() === $movCountAfterDispatch, 'no duplicate movement on retry');

    // 5. Nhận thiếu (nhận 7/10) -> giữ phần lệch 3 ở trạng thái đối soát, không tự ghi mất
    $line = DB::table('whs_transfer_lines')->where('transfer_id', $dispatch['transfer_id'])->first();
    $recv = $service->receive($actor, $dispatch['transfer_id'], [$line->id => 7], 'RCV-1-'.$tag);
    $lineAfter = DB::table('whs_transfer_lines')->where('id', $line->id)->first();
    expectTransfer($recv['status'] === 'partially_received' && $recv['reconciliation_required'] === true, 'partial receipt flags reconciliation');
    expectTransfer((float) $lineAfter->discrepancy_qty === 3.0 && $lineAfter->reconciliation_status === 'pending_reconciliation', 'discrepancy preserved');
    expectTransfer($buckets['W2:B2:SKU-A'] === 12.0 && $buckets['IN_TRANSIT'] === 3.0, 'destination received qty only');

    // 6. Hủy sau xuất trên phiếu mới -> sinh movement hoàn chuyển đối ứng, không xóa lịch sử
    $dispatch2 = $service->dispatch($actor, [
        'transfer_ref' => 'TRF-2-'.$tag,
        'source_warehouse_id' => 'W1',
        'source_location_id' => 'B1',
        'dest_warehouse_id' => 'W2',
        'dest_location_id' => 'B2',
        'business_key' => 'BK-2-'.$tag,
        'idempotency_key' => 'IK-2-'.$tag,
        'lines' => [['sku_id' => 'SKU-A', 'uom' => 'EA', 'qty' => 4]],
    ]);
    $rev = $service->cancelAfterDispatch($actor, $dispatch2['transfer_id'], 'Hủy chuyến do đổi kế hoạch', 'REV-2-'.$tag);
    expectTransfer($rev['status'] === 'reversed', 'cancel after dispatch reversed');
    expectTransfer(
        DB::table('whs_transfer_movements')
            ->where('transfer_id', $dispatch2['transfer_id'])
            ->whereIn('leg', ['reversal_in_transit', 'reversal_source'])
            ->count() === 2,
        'reversal movements recorded with history preserved'
    );

    // 7. Lỗi giữa transaction -> rollback bản ghi transfer nửa chừng
    $failOnApply = true;
    try {
        $service->dispatch($actor, [
            'transfer_ref' => 'TRF-ERR-'.$tag,
            'source_warehouse_id' => 'W1',
            'source_location_id' => 'B1',
            'dest_warehouse_id' => 'W2',
            'dest_location_id' => 'B2',
            'business_key' => 'BK-ERR-'.$tag,
            'idempotency_key' => 'IK-ERR-'.$tag,
            'lines' => [['sku_id' => 'SKU-A', 'uom' => 'EA', 'qty' => 1]],
        ]);
        throw new RuntimeException('Expected failure');
    } catch (RuntimeException) {
        expectTransfer(!DB::table('whs_transfers')->where('idempotency_key', 'IK-ERR-'.$tag)->exists(), 'transaction rollback on failure');
    }
    $failOnApply = false;

    // 8. Guard recovery khi bảng đã có dữ liệu
    try {
        $migration->down();
        throw new RuntimeException('Unsafe rollback allowed');
    } catch (RuntimeException $e) {
        expectTransfer(str_starts_with($e->getMessage(), 'Stop recovery:'), 'protect transfer ledger on down()');
    }

    // 9. Replay receive/cancel: cùng key + payload trả kết quả cũ, payload khác -> 409, không ghi thêm
    $state = fn() => [DB::table('whs_transfer_movements')->count(), DB::table('whs_transfer_actions')->count(), $source->buckets];
    $snap = $state();
    $again = $service->receive($actor, $dispatch['transfer_id'], [$line->id => 7], 'RCV-1-'.$tag);
    expectTransfer($again['replayed'] === true && $again['status'] === 'partially_received', 'receive replay');
    deniedTransfer(409, fn() => $service->receive($actor, $dispatch['transfer_id'], [$line->id => 6], 'RCV-1-'.$tag), 'receive key conflict');
    $again = $service->cancelAfterDispatch($actor, $dispatch2['transfer_id'], 'Hủy chuyến do đổi kế hoạch', 'REV-2-'.$tag);
    expectTransfer($again['replayed'] === true && $again['status'] === 'reversed', 'cancel replay');
    deniedTransfer(409, fn() => $service->cancelAfterDispatch($actor, $dispatch2['transfer_id'], 'Lý do khác', 'REV-2-'.$tag), 'cancel key conflict');
    expectTransfer($state() === $snap, 'no duplicate movement or stock effect on replay');

    // 10. Hủy sau nhận một phần: chỉ hoàn phần còn in-transit (3), hàng đã nhận (7) ở lại đích
    $before = $source->buckets;
    $service->cancelAfterDispatch($actor, $dispatch['transfer_id'], 'Hoàn phần chưa nhận', 'REV-1-'.$tag);
    expectTransfer($source->buckets['IN_TRANSIT'] === $before['IN_TRANSIT'] - 3.0
        && $source->buckets['W1:B1:SKU-A'] === $before['W1:B1:SKU-A'] + 3.0
        && $source->buckets['W2:B2:SKU-A'] === $before['W2:B2:SKU-A'], 'cancel remaining after partial receipt');
    $after = DB::table('whs_transfer_lines')->where('id', $line->id)->first();
    expectTransfer($after->reconciliation_status === 'resolved' && (float) $after->received_qty === 7.0, 'reconciliation resolved');
    $snap = $state();
    $service->cancelAfterDispatch($actor, $dispatch['transfer_id'], 'Hoàn phần chưa nhận', 'REV-1-'.$tag);
    expectTransfer($state() === $snap, 'partial cancel replay');
    deniedTransfer(409, fn() => $service->cancelAfterDispatch($actor, $dispatch['transfer_id'], 'Lần nữa', 'REV-1B-'.$tag), 'cannot reverse twice');

    // 11. Phiếu nhiều dòng: dispatch, nhận, hủy; input sai bị 422
    $source->buckets['W1:B1:SKU-B'] = 10.0;
    $multi = $service->dispatch($actor, [
        'transfer_ref' => 'TRF-M-'.$tag, 'source_warehouse_id' => 'W1', 'source_location_id' => 'B1',
        'dest_warehouse_id' => 'W2', 'dest_location_id' => 'B2',
        'business_key' => 'BK-M-'.$tag, 'idempotency_key' => 'IK-M-'.$tag,
        'lines' => [['sku_id' => 'SKU-A', 'uom' => 'EA', 'qty' => 2], ['sku_id' => 'SKU-B', 'uom' => 'EA', 'qty' => 3]],
    ]);
    $ids = DB::table('whs_transfer_lines')->where('transfer_id', $multi['transfer_id'])->orderBy('sku_id')->pluck('id')->all();
    deniedTransfer(422, fn() => $service->receive($actor, $multi['transfer_id'], ['khong-ton-tai' => 1], 'BAD-1-'.$tag), 'reject unknown line');
    deniedTransfer(422, fn() => $service->receive($actor, $multi['transfer_id'], [$ids[0] => 'abc'], 'BAD-2-'.$tag), 'reject non-numeric qty');
    deniedTransfer(422, fn() => $service->receive($actor, $multi['transfer_id'], [$ids[0] => 99], 'BAD-3-'.$tag), 'reject excess qty');
    $r = $service->receive($actor, $multi['transfer_id'], [$ids[0] => 1, $ids[1] => 1], str_repeat('k', 160));
    expectTransfer($r['status'] === 'partially_received', 'multi-line partial receipt with max-length key');
    $r = $service->cancelAfterDispatch($actor, $multi['transfer_id'], 'Hoàn phần còn lại', 'REV-M-'.$tag);
    expectTransfer($r['status'] === 'reversed', 'multi-line cancel');

    // 12. whs_transfer_movements chỉ là audit: service không tự ghi ledger tồn dùng chung
    if (Schema::hasTable('whs_stock_movements')) {
        expectTransfer(DB::table('whs_stock_movements')->count() === 0, 'no direct shared ledger write');
    }

    // 13. Recovery guard cho bảng action
    try {
        $actions->down();
        throw new RuntimeException('Unsafe rollback allowed');
    } catch (RuntimeException $e) {
        expectTransfer(str_starts_with($e->getMessage(), 'Stop recovery:'), 'protect action receipts on down()');
    }

    // Kiểm tra actor thiếu permission tổng
    deniedTransfer(403, fn() => $service->dispatch($deniedActor, [
        'transfer_ref' => 'TRF-NOACC-'.$tag,
        'source_warehouse_id' => 'W1',
        'source_location_id' => 'B1',
        'dest_warehouse_id' => 'W2',
        'dest_location_id' => 'B2',
        'business_key' => 'BK-NOACC-'.$tag,
        'idempotency_key' => 'IK-NOACC-'.$tag,
        'lines' => [['sku_id' => 'SKU-A', 'uom' => 'EA', 'qty' => 1]],
    ]), 'deny without access Inventory');
} finally {
    DB::rollBack();
}
echo "WHS-AC-03 verification completed.\n";
