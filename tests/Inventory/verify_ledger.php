<?php
// Dedicated empty database ONLY. DDL is not covered by a MySQL test transaction.
use App\Models\User;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;
use Modules\Inventory\Receipts\{ReceiptService, ReceiptSource};
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

if (PHP_SAPI !== 'cli') exit(1);
$memory = in_array('--sqlite', $argv, true);
if ($memory) putenv('APP_ENV=testing');
putenv('CACHE_STORE=array');
putenv('SESSION_DRIVER=array');
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->instance('request', Illuminate\Http\Request::create('http://localhost'));
$app->make(Illuminate\Contracts\Http\Kernel::class)->bootstrap();
if (!$app->environment('testing')) throw new RuntimeException('Require testing environment');
config(['cache.default'=>'array','permission.cache.store'=>'array','session.driver'=>'array']);
if ($memory) {
    config(['database.connections.ledger_memory'=>[
        'driver'=>'sqlite','database'=>':memory:','foreign_key_constraints'=>true,
    ]]);
    DB::setDefaultConnection('ledger_memory');
} elseif (DB::getDriverName() !== 'mysql' ||
    !preg_match('/^ledger_test_[a-z0-9_]+$/D', DB::selectOne('SELECT DATABASE() AS db')->db ?? '')
    || DB::select('SHOW TABLES')) {
    throw new RuntimeException('Require a NEW empty ledger_test_* database');
}
function checkLedger(bool $ok, string $case): void
{
    if (!$ok) { fwrite(STDERR, "FAIL $case\n"); exit(1); }
    echo "OK $case\n";
}
function snapshotLedger(): array
{
    $state = [];
    foreach (['whs_receipts'=>'id','whs_receipt_lines'=>'id','whs_receipt_results'=>'receipt_id',
        'whs_stock_movements'=>'id'] as $table=>$order) {
        $query = DB::table($table)->orderBy($order);
        if ($table==='whs_stock_movements') $query->select('id','receipt_line_id','quantity_delta','posted_at');
        $state[$table] = $query->get()->toJson();
    }
    return $state;
}
foreach (['2026_12_14_000000_create_users_table','2026_12_14_000002_create_permission_tables'] as $file) {
    (require database_path("migrations/$file.php"))->up();
}
$path = base_path('Modules/Inventory/Database/Migrations/');
(require $path.'2026_12_23_000001_create_whs_receipts.php')->up();
(require $path.'2026_12_23_000002_create_whs_receipt_results.php')->up();
$ledger = require $path.'2026_12_30_000001_share_stock_ledger.php';
$user = User::create(['name'=>'Ledger','email'=>'ledger@test.invalid','password'=>Str::random(36)]);
$user->givePermissionTo(Permission::findOrCreate('access Inventory','web'));
$source = new class implements ReceiptSource {
    public function authorize(User $actor,string $module,string $id,string $warehouse,string $location): void
    {
        abort_unless($module==='Fixture' && $warehouse===str_repeat('W',100) && $location===str_repeat('L',100),403);
    }
    public function confirmationKeys(User $actor,string $module,string $sourceId,string $eventId): ?array
    {
        return ['business_key'=>'B-'.$eventId,'idempotency_key'=>'K-'.$eventId];
    }
    public function lockForReceipt(User $actor,array $reference): array
    {
        return $reference + ['lines'=>array_map(fn($i)=>[
            'source_line_id'=>"Line$i",'sku'=>str_repeat('S',99).$i,'uom'=>'EA','expected_qty'=>10,
            'lot_required'=>false,'serial_required'=>false,'expiry_required'=>false,
        ],[1,2,3])];
    }
};
$service = new ReceiptService($source);
$confirm = fn($event,$qty=8)=>$service->confirm($user,[
    'source_module'=>'Fixture','source_id'=>'PO-TEST','source_version'=>'1',
    'warehouse_id'=>str_repeat('W',100),'location_id'=>str_repeat('L',100),
    'request_id'=>(string)Str::uuid(),'source_event_id'=>$event,'business_key'=>'B-'.$event,
    'idempotency_key'=>'K-'.$event,'lines'=>array_map(fn($i,$n)=>[
        'source_line_id'=>"Line$i",'received_qty'=>10,'accepted_qty'=>$n,'rejected_qty'=>10-$n,
        'reason'=>$n===10?null:'Damaged',
    ],[1,2,3],[$qty,10,0]),
]);
$old = $confirm('old');
$stock = 'whs_stock_movements';
$ops = 'whs_stock_operations';
$first = $old['lines'][0]->movement_id;
checkLedger(DB::table($stock)->count()===2 && !Schema::hasTable($ops),'legacy receipt with three lines and two movements');
DB::table($stock)->where('id',$first)->update(['quantity_delta'=>7]);
try {
    $ledger->up();
    checkLedger(false,'invalid legacy data accepted');
} catch (RuntimeException $e) {
    checkLedger(str_starts_with($e->getMessage(),'Reconcile') && !Schema::hasTable($ops),'inconsistent legacy quantity stopped before DDL');
}
DB::table($stock)->where('id',$first)->update(['quantity_delta'=>8]);
$before = snapshotLedger();
$ledger->up();
checkLedger($before===snapshotLedger(),'all legacy IDs, quantities, timestamps and confirmations preserved');
$m = DB::table($stock)->where('id',$first)->first();
checkLedger($m->operation_id===$old['receipt_id'] && $m->source_line_id===$m->receipt_line_id
    && $m->sku===str_repeat('S',99).'1' && $m->warehouse_id===str_repeat('W',100)
    && $m->location_id===str_repeat('L',100) && $m->uom==='EA','100 character fields and source links');
$retry = $confirm('old');
checkLedger($retry['replayed'] && $retry['event_id']===$old['event_id'] && $retry['lines']==$old['lines']
    && $before===snapshotLedger(),'legacy replay keeps event and movement IDs');
try {
    $confirm('old',7);
    checkLedger(false,'changed payload accepted');
} catch (HttpExceptionInterface $e) {
    checkLedger($e->getStatusCode()===409,'same key changed payload conflicts');
}
$new = $confirm('new');
checkLedger(DB::table($ops)->count()===2 && DB::table($stock)->where('operation_id',$new['receipt_id'])
    ->sum('quantity_delta')==18 && $new['lines'][2]->movement_id===null,'post-upgrade receipt only posts accepted amounts');
$both = snapshotLedger();
$ledger->down();
checkLedger(!Schema::hasColumn($stock,'operation_id') && $both===snapshotLedger(),'down restores both receipts without loss');
$ledger->up();
checkLedger($both===snapshotLedger() && $confirm('new')['replayed'],'upgrade again with stable replay');

// Schema probes only. These fixtures are not MF-03 / MF-04 production services.
function operationFixture(string $kind, string $key): string
{
    $id = (string) Str::uuid();
    DB::table('whs_stock_operations')->insert([
        'operation_id'=>$id,'source_type'=>$kind,'source_id'=>'DOC-1',
        'idempotency_key'=>$key,'payload_hash'=>hash('sha256',$key),
    ]);
    return $id;
}
function legFixture(string $id,string $line,string $type,int $qty,bool $transit=false): void
{
    DB::table('whs_stock_movements')->insert([
        'id'=>(string) Str::uuid(),'operation_id'=>$id,'receipt_line_id'=>null,
        'source_type'=>$type==='adjustment'?'adjustment':'transfer','source_line_id'=>$line,
        'movement_type'=>$type,'sku'=>'SKU-'.$line,'uom'=>'EA',
        'warehouse_id'=>$transit?null:($type==='dispatch_out'?'W1':'W2'),
        'location_id'=>$transit?null:'L1','stock_bucket'=>$transit?'in_transit':'on_hand',
        'quantity_delta'=>$qty,'posted_at'=>now('UTC'),
    ]);
}
function rejectLedger(callable $attempt,string $case): void
{
    try {
        $attempt();
    } catch (Illuminate\Database\QueryException $e) {
        checkLedger(in_array((int)$e->errorInfo[1],[19,1062,3819],true),$case);
        return;
    }
    checkLedger(false,$case);
}
$counts = fn()=>[DB::table($ops)->count(), DB::table($stock)->count()];
$start = $counts();
rejectLedger(function () {
    DB::transaction(function () {
        $id = operationFixture('transfer','broken');
        legFixture($id,'1','dispatch_out',-5);
        legFixture($id,'1','transit_in',-5,true);
    });
},'invalid second leg rejected');
checkLedger($start===$counts(),'rollback removed first leg and operation');
$dispatch = DB::transaction(function () {
    $id = operationFixture('transfer','dispatch-1');
    foreach (['1'=>5,'2'=>4] as $line=>$qty) {
        legFixture($id,(string)$line,'dispatch_out',-$qty);
        legFixture($id,(string)$line,'transit_in',$qty,true);
    }
    return $id;
});
checkLedger(DB::table($stock)->where('operation_id',$dispatch)->count()===4,'two transfer lines share one operation');
rejectLedger(fn()=>operationFixture('transfer','dispatch-1'),'duplicate operation key blocked');
rejectLedger(fn()=>legFixture($dispatch,'1','transit_in',5,true),'duplicate line leg blocked');
rejectLedger(fn()=>legFixture($dispatch,'3','transit_in',1,false),'transit cannot use physical location');
foreach ([2,1] as $index=>$amount) {
    DB::transaction(function () use ($index,$amount) {
        $id = operationFixture('transfer','partial-'.$index);
        legFixture($id,'1','transit_out',-$amount,true);
        legFixture($id,'1','receive_in',$amount);
    });
}
$sum = fn($bucket,$warehouse)=> (int) DB::table($stock)->where('source_type','transfer')
    ->where('source_line_id','1')->where('stock_bucket',$bucket)->where('warehouse_id',$warehouse)->sum('quantity_delta');
checkLedger($sum('on_hand','W1')===-5 && $sum('on_hand','W2')===3 && $sum('in_transit',null)===2,
    'two partial receipts keep 2 in transit outside physical buckets');
$adjust = operationFixture('adjustment','adjust-1');
legFixture($adjust,'A','adjustment',1);
checkLedger(DB::table($stock)->where('operation_id',$adjust)->whereNull('receipt_line_id')->exists(),
    'non-receipt movement has no receipt FK');
$beforeRecovery = $counts();
try {
    $ledger->down();
    checkLedger(false,'unsafe recovery');
} catch (RuntimeException $e) {
    checkLedger(str_starts_with($e->getMessage(),'Stop recovery:') && $counts()===$beforeRecovery,
        'refuse lossy rollback with transfer or adjustment');
}
checkLedger($confirm('old')['replayed'] && $counts()===$beforeRecovery,'receipt replay unaffected by other movement types');
echo "PASS ledger migration and recovery\n";
