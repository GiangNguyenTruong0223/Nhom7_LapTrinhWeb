<?php

// Run only against an isolated migrated test database.
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Counts\StockCountService;
use Spatie\Permission\Models\Permission;

if (PHP_SAPI !== 'cli') exit(1);
$memory = in_array('--sqlite', $argv, true);
if ($memory) putenv('APP_ENV=testing');
putenv('CACHE_STORE=array');
putenv('SESSION_DRIVER=array');
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->instance('request', Request::create('http://localhost'));
$app->make(Kernel::class)->bootstrap();
if ($app->environment('production')) throw new RuntimeException('Use a local test database.');

if ($memory) {
    config(['database.connections.count_test'=>[
        'driver'=>'sqlite','database'=>':memory:','foreign_key_constraints'=>true,
    ]]);
    DB::setDefaultConnection('count_test');
    foreach (['2026_12_14_000000_create_users_table','2026_12_14_000002_create_permission_tables'] as $name) {
        (require database_path("migrations/$name.php"))->up();
    }
    $migration = require base_path('Modules/Inventory/Database/Migrations/2026_12_23_000001_create_whs_receipts.php');
    $migration->up();
    $mf04 = require base_path('Modules/Inventory/Database/Migrations/2026_12_28_000001_create_whs_stock_counts.php');
    $mf04->up();
}

function verifyCount(bool $ok, string $case): void
{
    if (!$ok) throw new RuntimeException('FAIL '.$case);
    echo "OK $case\n";
}

$actor = 'count-manager';
$authorizer = fn(string $ability, string $actor) => in_array($ability, ['count Inventory', 'approve Inventory'], true);
$service = new StockCountService();

DB::beginTransaction();
try {
    $count = $service->start([
        'warehouse_id'=>'W1',
        'location_id'=>'A1',
        'created_by'=>$actor,
        'idempotency_key'=>'count-001',
    ], $authorizer);

    $line = DB::table('whs_stock_count_lines')->where('count_id',$count['id'])->first();
    if (!$line) {
        $lineId = (string) Illuminate\Support\Str::uuid();
        DB::table('whs_stock_count_lines')->insert([
            'id'=>$lineId,'count_id'=>$count['id'],'sku'=>'SKU-01','uom'=>'EA',
            'location_id'=>'A1','snapshot_qty'=>10,'counted_qty'=>null,'recount_qty'=>null,
            'difference_qty'=>0,'recount_required'=>false,'status'=>'counting','version'=>1,
            'idempotency_key'=>'line-test-001','created_at'=>now(),'updated_at'=>now(),
        ]);
        $line = DB::table('whs_stock_count_lines')->where('id',$lineId)->first();
    }

    $counted = $service->submitCount($count['id'], $line->id, 8, 1, $actor, $authorizer);
    verifyCount((bool) $counted['recount_required'], 'discrepancy requires recount');

    $recount = $service->submitRecount($count['id'], $line->id, 8, 2, $actor, $authorizer);
    verifyCount((int) $recount['difference_qty'] === -2, 'recount difference');

    $pending = $service->submitApproval($count['id'], $actor, $authorizer);
    verifyCount($pending['status'] === 'pending_approval', 'count ready for approval');

    $approved = $service->approve(
        $count['id'], 'Chênh lệch kiểm kê đã đếm lại', $actor, 'approval-001', $authorizer
    );
    verifyCount($approved['status'] === 'approved' && !$approved['ledger_posted'], 'approved adjustment pending ledger');

    $again = $service->approve(
        $count['id'], 'Chênh lệch kiểm kê đã đếm lại', $actor, 'approval-001', $authorizer
    );
    verifyCount(($again['replayed'] ?? false) === true, 'approval retry replay');

    $sameCount = $service->start([
        'warehouse_id'=>'W1',
        'location_id'=>'A1',
        'created_by'=>$actor,
        'idempotency_key'=>'count-001',
    ], $authorizer);
    verifyCount($sameCount['id'] === $count['id'], 'count retry replay');

    DB::rollBack();
} catch (Throwable $error) {
    DB::rollBack();
    throw $error;
}

echo "PASS WHS-MF-04/AC-04 isolated checks\n";
