<?php
// WHS-MF-01 / WHS-AC-01. Run on an isolated, migrated test database only.
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Inventory\Receipts\{ReceiptSource, ReceiptService};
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
config(['cache.default'=>'array','permission.cache.store'=>'array','session.driver'=>'array']);
function expectReceipt(bool $ok, string $case): void
{
    if (!$ok) {
        throw new RuntimeException('FAIL '.$case);
    }
    echo "OK $case\n";
}
function deniedReceipt(int $code, callable $operation, string $case): void
{
    try {
        $operation();
    } catch (HttpException $error) {
        expectReceipt($error->getStatusCode() === $code, $case);
        return;
    }
    throw new RuntimeException('Unexpected success '.$case);
}

if ($memory) {
    config(['database.connections.inv_test'=>[
        'driver'=>'sqlite','database'=>':memory:','foreign_key_constraints'=>true,
    ]]);
    DB::setDefaultConnection('inv_test');
    foreach (['2026_12_14_000000_create_users_table','2026_12_14_000002_create_permission_tables'] as $name) {
        (require database_path("migrations/$name.php"))->up();
    }
    $migration = require base_path('Modules/Inventory/Database/Migrations/2026_12_23_000001_create_whs_receipts.php');
    $results = require base_path('Modules/Inventory/Database/Migrations/2026_12_23_000002_create_whs_receipt_results.php');
    $migration->up();
    $results->up();
    $results->down();
    $migration->down();
    foreach (['whs_receipts','whs_receipt_lines','whs_stock_movements','whs_receipt_results'] as $table) {
        expectReceipt(!Illuminate\Support\Facades\Schema::hasTable($table), "down $table");
    }
    $migration->up();
    $results->up();
    (require base_path('Modules/Inventory/Database/Migrations/2026_12_30_000001_share_stock_ledger.php'))->up();
}
DB::beginTransaction();
try {
    app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $tag = Str::random(12);
    $make = fn($name)=>User::create(['name'=>$name,'email'=>$name.$tag.'@test.invalid','password'=>Str::random(30)]);
    $user = $make('receiver');
    $other = $make('denied');
    $user->givePermissionTo(Permission::findOrCreate('access Inventory','web'));
    $counts = fn()=>array_map(fn($t)=>DB::table($t)->count(), ['whs_receipts','whs_receipt_lines','whs_stock_movements','whs_receipt_results']);
    $start = $counts();
    $ref = ['source_module'=>'Fixture','source_id'=>'PO-'.$tag,'source_version'=>'2',
        'warehouse_id'=>'W1','location_id'=>'B1','business_key'=>'D-'.$tag];
    $source = (function () use ($ref) {
        // Independent test record, never registered in the application.
        return new class($ref) implements ReceiptSource
        {
            public bool $allowed = true;
            public bool $shortage = false;
            public function __construct(public array $record) {}
            public function authorize(User $actor, string $module, string $id, string $warehouse, string $location): void
            {
                abort_unless($this->allowed && $warehouse === 'W1' && $location === 'B1'
                    && $module === 'Fixture' && $id === $this->record['source_id'], 403);
            }
            public function confirmationKeys(User $actor, string $module, string $sourceId, string $eventId): ?array
            {
                // This mapping exists only for this fixture, not for Purchase.
                return $eventId === 'SRC1' ? [
                    'business_key'=>$this->record['business_key'],
                    'idempotency_key'=>'fixture-'.$this->record['source_id'],
                ] : null;
            }
            public function lockForReceipt(User $actor, array $reference): array
            {
                return $this->record + ['lines'=>[[
                    'source_line_id'=>'L1','sku'=>'A','uom'=>'EA','expected_qty'=>10,
                    'lot_required'=>true,'serial_required'=>false,'expiry_required'=>true,
                    'shortage_authorized'=>$this->shortage,
                ]]];
            }
        };
    })();
    $service = new ReceiptService($source);
    $line = ['source_line_id'=>'L1','received_qty'=>9,'accepted_qty'=>8,'rejected_qty'=>1,
        'lot'=>'LOT1','expiry'=>'2027-10-01','reason'=>'Thiếu 1, hỏng 1'];
    $data = $ref + ['request_id'=>'REQ1','source_event_id'=>'SRC1','idempotency_key'=>'K-'.$tag,'lines'=>[$line]];
    $submit = fn($change=[])=>$service->confirm($user, array_replace_recursive($data,$change));
    deniedReceipt(403,fn()=>$service->confirm($other,$data),'module ACL');
    deniedReceipt(403,fn()=>$submit(['warehouse_id'=>'W2']),'warehouse ACL');
    deniedReceipt(409,fn()=>$submit(['source_version'=>'1']),'stale version');
    deniedReceipt(409,fn()=>$submit(),'unverified partial receipt');
    $source->shortage = true;
    deniedReceipt(409,fn()=>$submit(['lines'=>[['serial'=>'S1']]]),'serial pending');
    deniedReceipt(409,fn()=>$submit(['lines'=>[['received_qty'=>11,'accepted_qty'=>10]]]),'excess pending');
    deniedReceipt(422,fn()=>$submit(['lines'=>[['accepted_qty'=>-1]]]),'negative');
    deniedReceipt(422,fn()=>$submit(['lines'=>[['accepted_qty'=>9]]]),'inconsistent quantities');
    deniedReceipt(422,fn()=>$submit(['lines'=>[['lot'=>null]]]),'missing lot');
    expectReceipt($counts()===$start,'no writes on rejection');
    if ($memory) {
        config(['app.key'=>'base64:'.base64_encode(random_bytes(32))]);
        $post = function (User $actor) use ($app, $data) {
            Illuminate\Support\Facades\Auth::forgetGuards();
            Illuminate\Support\Facades\Auth::guard('web')->setUser($actor);
            $request = Illuminate\Http\Request::create('/modules/inventory/receipts/confirm', 'POST',
                [], [], [], ['HTTP_ACCEPT'=>'application/json','CONTENT_TYPE'=>'application/json'], json_encode($data));
            return $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request)->getStatusCode();
        };
        expectReceipt($post($other)===403, 'HTTP forbidden');
        expectReceipt($post($user)===503, 'HTTP missing source');
    }
    deniedReceipt(409,fn()=>$submit(['source_event_id'=>'UNKNOWN']), 'unresolved source event');
    expectReceipt($counts()===$start, 'unresolved event writes nothing');
    $opCount = DB::table('whs_stock_operations')->count();
    $fail = true;
    DB::listen(function ($query) use (&$fail) {
        if ($fail && str_contains(strtolower($query->sql),'insert into') && str_contains($query->sql,'whs_stock_movements')) {
            $fail = false;
            throw new RuntimeException('injected movement failure');
        }
    });
    try {
        $submit();
        throw new RuntimeException('Fault not triggered');
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'injected movement failure') throw $e;
    }
    expectReceipt(!$fail && $counts()===$start,'rollback after movement');
    expectReceipt(DB::table('whs_stock_operations')->count()===$opCount, 'operation rolled back');
    $first = $submit();
    $id = $first['receipt_id'];
    $movement = DB::table('whs_stock_movements as m')
        ->join('whs_receipt_lines as l','l.id','=','m.receipt_line_id')
        ->join('whs_receipts as r','r.id','=','l.receipt_id')
        ->where('r.id',$id)->where('r.source_id',$ref['source_id'])->where('l.source_line_id','L1')
        ->where('l.lot','LOT1')->where('l.received_qty',9)->where('l.rejected_qty',1)
        ->where('l.accepted_qty',8)->where('l.expected_qty',10)->value('m.quantity_delta');
    expectReceipt(!$first['replayed'] && (int)$movement===8,'source and accepted movement +8');
    expectReceipt($first['source_id']===$ref['source_id'] && $first['source_version']==='2'
        && $first['source_event_id']==='SRC1' && $first['original_request_id']==='REQ1'
        && $first['lines'][0]->uom==='EA' && $first['lines'][0]->sku==='A', 'result references');
    $again = $submit(['request_id'=>'REQ2']);
    expectReceipt($again['replayed'] && $again['event_id']===$first['event_id']
        && $again['request_id']==='REQ2' && $again['original_request_id']==='REQ1', 'stable confirmation event');
    foreach ([$submit(),$submit(['idempotency_key'=>'retry-'.$tag])] as $retry) {
        expectReceipt($retry['replayed'] && $retry['receipt_id']===$id && $retry['lines']==$first['lines'],'replay');
    }
    deniedReceipt(409,fn()=>$submit(['lines'=>[['accepted_qty'=>7,'rejected_qty'=>2]]]),'key conflict');
    $changedKeys = ['business_key'=>'other-business-'.$tag,
        'idempotency_key'=>'other-key-'.$tag,'request_id'=>'REQ-RETRY'];
    $same = $submit($changedKeys);
    expectReceipt($same['replayed'] && $same['request_id']==='REQ-RETRY'
        && $same['receipt_id']===$id && $same['event_id']===$first['event_id']
        && $same['lines']==$first['lines'] && $same['business_key']===$first['business_key']
        && $same['idempotency_key']===$first['idempotency_key'], 'same source event, both client keys changed');
    deniedReceipt(409,fn()=>$submit($changedKeys + ['lines'=>[['accepted_qty'=>7,'rejected_qty'=>2]]]),
        'changed payload and keys for same source event');
    expectReceipt($counts()===array_map(fn($n)=>$n+1,$start), 'one receipt and movement after event retries');
    $source->allowed = false;
    deniedReceipt(403,fn()=>$submit(),'revoked permission on replay');
    expectReceipt($counts()===array_map(fn($n)=>$n+1,$start),'one receipt, line and movement');
    $source->allowed = true;
    $source->record['source_id'] .= '-2';
    $source->record['business_key'] .= '-2';
    $second = $submit($source->record + ['request_id'=>'REQ3','source_event_id'=>null,'idempotency_key'=>'reject-'.$tag,
        'lines'=>[['received_qty'=>10,'accepted_qty'=>0,'rejected_qty'=>10,'reason'=>'Hỏng toàn bộ']]]);
    expectReceipt($first['event_id']!==$second['event_id'] && $second['source_event_id']===null, 'independent results');
    expectReceipt($second['lines'][0]->movement_id===null && $counts()[2]===$start[2]+1,'all rejected');
    $plainRetry = $submit($source->record + ['request_id'=>'REQ4','source_event_id'=>null,
        'idempotency_key'=>'reject-'.$tag,
        'lines'=>[['received_qty'=>10,'accepted_qty'=>0,'rejected_qty'=>10,'reason'=>'Hỏng toàn bộ']]]);
    expectReceipt($plainRetry['replayed'] && $plainRetry['receipt_id']===$second['receipt_id'],
        'retry without source event');
    if ($memory) {
        try {
            $results->down();
            throw new RuntimeException('Unsafe result rollback');
        } catch (RuntimeException $e) {
            expectReceipt(str_starts_with($e->getMessage(), 'Stop recovery:'), 'protect confirmation IDs');
        }
        try {
            $migration->down();
            throw new RuntimeException('Unsafe rollback');
        } catch (RuntimeException $e) {
            expectReceipt(str_starts_with($e->getMessage(), 'Stop recovery:'), 'protect ledger');
        }
    }
} finally {
    DB::rollBack();
}
echo "PENDING serial uniqueness, excess approval, real source, concurrent sessions.\n";
