<?php
// Run only against an isolated local database. The fixture exists in this CLI process only.
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Support\Str;
use Modules\Inventory\Receipts\ReceiptSource;
use Spatie\Permission\Models\Permission;

if (PHP_SAPI !== 'cli') exit(1);
$memory = in_array('--sqlite', $argv, true);
if ($memory) putenv('APP_ENV=testing');
putenv('CACHE_STORE=array');
putenv('SESSION_DRIVER=array');
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->instance('request', Request::create('http://localhost'));
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
if (!$app->environment('testing')) throw new RuntimeException('Require APP_ENV=testing');
config(['app.key'=>'base64:'.base64_encode(random_bytes(32)), 'session.driver'=>'array',
    'cache.default'=>'array','permission.cache.store'=>'array','app.debug'=>false]);
if ($memory) {
    config(['database.connections.ui_test'=>['driver'=>'sqlite','database'=>':memory:','foreign_key_constraints'=>true]]);
    DB::setDefaultConnection('ui_test');
    foreach (['2026_12_14_000000_create_users_table','2026_12_14_000002_create_permission_tables'] as $name) {
        (require database_path("migrations/$name.php"))->up();
    }
    foreach (['000001_create_whs_receipts','000002_create_whs_receipt_results'] as $name) {
        (require base_path("Modules/Inventory/Database/Migrations/2026_12_23_$name.php"))->up();
    }
}
function verifyUI(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException("FAIL $label");
    echo "OK $label\n";
}
DB::beginTransaction();
try {
    app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $tag = Str::random(12);
    $make = fn($name)=>User::create(['name'=>$name,'email'=>$name.$tag.'@test.invalid','password'=>Str::random(30)]);
    $owner = $make('owner');
    $denied = $make('denied');
    $owner->givePermissionTo(Permission::findOrCreate('access Inventory','web'));
    $call = function (?User $actor, string $path='', array $data=[]) use ($kernel) {
        Auth::forgetGuards();
        if ($actor) Auth::guard('web')->setUser($actor);
        $json = $path === '/confirm';
        $request = Request::create('http://localhost/modules/inventory/receipts'.$path,
            $path ? 'POST' : 'GET', $json ? [] : $data, [], [],
            $json ? ['HTTP_ACCEPT'=>'application/json','CONTENT_TYPE'=>'application/json'] : [],
            $json ? json_encode($data, JSON_THROW_ON_ERROR) : null);
        return $kernel->handle($request);
    };
    verifyUI($call(null)->getStatusCode()===302, 'guest redirect');
    foreach (['','/lookup','/confirm'] as $path) {
        verifyUI($call($denied,$path)->getStatusCode()===403, 'server ACL receipts'.$path);
    }
    $page = $call($owner);
    verifyUI($page->isOk() && str_contains($page->getContent(),'Chưa kết nối nguồn'), 'page warns without source');
    foreach (['/lookup','/confirm'] as $path) {
        verifyUI($call($owner,$path)->getStatusCode()===503, 'missing source '.$path);
    }
    $source = new class($tag) implements ReceiptSource {
        public bool $allowed = true;
        public bool $serial = false;
        public function __construct(private string $tag) {}
        public function authorize(User $actor,string $module,string $id,string $warehouse,string $location): void
        {
            abort_unless($this->allowed && $module==='Fixture' && $id==='PO-17'
                && $warehouse==='W1' && $location==='A-03',403);
        }
        public function confirmationKeys(User $actor,string $module,string $sourceId,string $eventId): ?array
        {
            return $eventId==='D-01' ? ['business_key'=>'B-'.$this->tag,'idempotency_key'=>'K-'.$this->tag] : null;
        }
        public function lockForReceipt(User $actor,array $reference): array
        {
            return ['source_module'=>'Fixture','source_id'=>'PO-17','source_version'=>'2',
                'warehouse_id'=>'W1','location_id'=>'A-03','business_key'=>'B-'.$this->tag,
                'lines'=>[['source_line_id'=>'01','sku'=>'SKU-017','uom'=>'EA','expected_qty'=>10,
                    'lot_required'=>true,'expiry_required'=>true,'serial_required'=>$this->serial,
                    'shortage_authorized'=>true]]];
        }
    };
    $app->instance(ReceiptSource::class, $source);
    // Optional Playwright transport. No listening socket or test endpoint in the app.
    if ($memory && in_array('--browser-stdio', $argv, true)) {
        echo "READY\n";
        while (($message = fgets(STDIN)) !== false) {
            [$path, $values] = json_decode($message, true, 512, JSON_THROW_ON_ERROR);
            if ($path === 'ledger') {
                $movements = DB::table('whs_stock_movements');
                echo json_encode([DB::table('whs_receipts')->count(), $movements->count(),
                    (int)$movements->sum('quantity_delta')])."\n";
                continue;
            }
            if (!in_array($path, ['', '/lookup', '/confirm'], true)) throw new RuntimeException('Bad path');
            $response = $call($owner, $path, $values);
            echo json_encode([$response->getStatusCode(), $response->getContent()], JSON_THROW_ON_ERROR)."\n";
        }
        return;
    }
    $query = ['mode'=>'source','source_module'=>'Fixture','source_id'=>'PO-17','source_version'=>'2',
        'warehouse_id'=>'W1','location_id'=>'A-03','source_event_id'=>'D-01'];
    $lookup = fn($changes=[])=>$call($owner,'/lookup',array_replace($query,$changes));
    verifyUI($lookup(['warehouse_id'=>'W2'])->getStatusCode()===403, 'deny warehouse lookup');
    verifyUI($lookup(['source_version'=>'1'])->getStatusCode()===409, 'stale lookup');
    verifyUI($lookup(['source_event_id'=>'unknown'])->getStatusCode()===409, 'unresolved event');
    $source->serial = true;
    verifyUI(str_contains($lookup()->getContent(),'quy tắc sê-ri'), 'serial blocked');
    $source->serial = false;
    $preview = $lookup();
    verifyUI($preview->isOk() && str_contains($preview->getContent(),'SKU-017')
        && str_contains($preview->getContent(),'name="expiry"'), 'render verified SKU and expiry');
    verifyUI(str_contains($preview->getContent(),'id="resultPanel"') &&
        str_contains($preview->getContent(),'id="review"'), 'review and result views');
    verifyUI(str_contains($preview->headers->get('Cache-Control'),'no-store'), 'receipt preview not cached');
    $draft = $preview->getOriginalContent()->getData()['draft'];
    $payload = $draft + ['lines'=>[['source_line_id'=>'01','received_qty'=>9,'accepted_qty'=>8,
        'rejected_qty'=>1,'reason'=>'Thiếu 1, hỏng 1','lot'=>'LOT-17','expiry'=>'2028-01-01']]];
    $submit = fn($changes=[])=>$call($owner,'/confirm',array_replace_recursive($payload,$changes));
    $before = DB::table('whs_stock_movements')->count();
    verifyUI($submit(['warehouse_id'=>'W2'])->getStatusCode()===403, 'deny warehouse confirmation');
    verifyUI($submit(['lines'=>[['accepted_qty'=>12]]])->getStatusCode()===422, 'invalid quantity');
    verifyUI($submit(['lines'=>[['reason'=>null]]])->getStatusCode()===422, 'missing reason');
    verifyUI($submit(['lines'=>[['lot'=>null]]])->getStatusCode()===422, 'missing lot');
    verifyUI($submit(['source_version'=>'1'])->getStatusCode()===409, 'stale confirmation');
    verifyUI(DB::table('whs_stock_movements')->count()===$before, 'rejections do not post');
    $first = $submit();
    verifyUI($first->getStatusCode()===201 && !$first->getData()->replayed, 'confirm via real HTTP controller');
    $id = $first->getData()->receipt_id;
    $retry = $submit();
    verifyUI($retry->getStatusCode()===200 && $retry->getData()->replayed &&
        $retry->getData()->receipt_id===$id && $retry->getData()->event_id===$first->getData()->event_id, 'same confirmation replay');
    verifyUI($submit(['lines'=>[['accepted_qty'=>7,'rejected_qty'=>2]]])->getStatusCode()===409, 'changed payload conflicts');
    $history = fn()=>$call($owner,'/lookup',['mode'=>'receipt','receipt_id'=>$id]);
    $view = $history();
    verifyUI($view->isOk() && str_contains($view->getContent(),'LOT-17') && str_contains($view->getContent(),$id), 'receipt history');
    verifyUI(str_contains($view->getContent(),'Dòng 01') && !str_contains($view->getContent(),'id="submitReceipt"'), 'read-only saved receipt');
    $source->allowed = false;
    $hidden = $history();
    verifyUI($hidden->getStatusCode()===404 && !str_contains($hidden->getContent(),'LOT-17'), 'history hidden after revocation');
    verifyUI($submit()->getStatusCode()===403, 'replay denied after revocation');
    verifyUI(DB::table('whs_stock_movements')->count()===$before+1 &&
        (int)DB::table('whs_stock_movements')->where('id',$first->getData()->lines[0]->movement_id)->value('quantity_delta')===8,
        'WHS-AC-01 single movement +8');
} finally {
    DB::rollBack();
}
echo "PENDING real source binding and warehouse ACL. No Purchase E2E.\n";
