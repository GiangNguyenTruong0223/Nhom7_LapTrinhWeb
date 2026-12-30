<?php

namespace Modules\Inventory\Receipts;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Support\Str;

final class ReceiptService
{
    public function __construct(private ReceiptSource $source) {}

    public function confirm(User $actor, array $input): array
    {
        abort_unless($actor->exists && $actor->can('access Inventory'), 403);
        $d = $this->validate($input);
        if (isset($d['source_event_id'])) {
            $this->authorize($actor, $d);
            // Resolve before hashing or replay lookup. The unique receipt indexes
            // arbitrate concurrent writes with the same source-owned keys.
            $keys = $this->source->confirmationKeys($actor, $d['source_module'],
                $d['source_id'], $d['source_event_id']);
            foreach (['business_key', 'idempotency_key'] as $key) {
                $value = $keys[$key] ?? null;
                abort_unless(is_string($value) && filled($value) && mb_strlen($value) <= 160,
                    409, 'Unresolved source event identity');
                $d[$key] = $value;
            }
        }
        $payload = $d;
        unset($payload['idempotency_key'], $payload['request_id'], $payload['source_event_id']);
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
        try {
            return DB::transaction(function () use ($actor, $d, $hash, $payload) {
                $this->authorize($actor, $d);
                if ($prior = $this->replay($d, $hash)) {
                    return $prior;
                }
                $reference = $payload;
                unset($reference['lines']);
                $record = $this->source->lockForReceipt($actor, $reference);
                foreach ($reference as $key => $value) {
                    abort_if(($record[$key] ?? null) !== $value, 409, 'Source or version conflict');
                }
                $lines = $this->verifiedLines($d['lines'], $record['lines'] ?? []);
                $id = (string) Str::uuid();
                $time = now('UTC');
                DB::table('whs_receipts')->insert($reference + [
                    'id' => $id, 'confirmed_by' => (string) $actor->getKey(),
                    'confirmed_at' => $time, 'payload_hash' => $hash,
                    'idempotency_key' => $d['idempotency_key'],
                ]);
                DB::table('whs_receipt_results')->insert([
                    'receipt_id'=>$id, 'request_id'=>$d['request_id'],
                    'source_event_id'=>$d['source_event_id'] ?? null, 'event_id'=>(string) Str::uuid(),
                ]);
                // Legacy path is retained for INV-02 databases before upgrade / after recovery.
                $shared = \Illuminate\Support\Facades\Schema::hasColumn('whs_stock_movements', 'operation_id');
                if ($shared) {
                    DB::table('whs_stock_operations')->insert([
                        'operation_id'=>$id, 'source_type'=>'receipt', 'source_id'=>$id,
                        'idempotency_key'=>$d['idempotency_key'], 'payload_hash'=>$hash,
                    ]);
                }
                foreach ($lines as $line) {
                    $lineId = (string) Str::uuid();
                    DB::table('whs_receipt_lines')->insert($line + ['id'=>$lineId, 'receipt_id'=>$id]);
                    if ($line['accepted_qty'] > 0) {
                        $metadata = $shared ? [
                            'operation_id'=>$id, 'source_type'=>'receipt', 'source_line_id'=>$lineId,
                            'movement_type'=>'receipt_in', 'stock_bucket'=>'on_hand',
                            'sku'=>$line['sku'], 'uom'=>$line['uom'],
                            'warehouse_id'=>$reference['warehouse_id'], 'location_id'=>$reference['location_id'],
                        ] : [];
                        DB::table('whs_stock_movements')->insert($metadata + [
                            'id'=>(string) Str::uuid(), 'receipt_line_id'=>$lineId,
                            'quantity_delta'=>$line['accepted_qty'], 'posted_at'=>$time,
                        ]);
                    }
                }
                return $this->result($id, false, $d['request_id']);
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            // A concurrent writer may have won. Read only after rollback.
            $this->authorize($actor, $d);
            return $this->replay($d, $hash) ?? throw $error;
        }
    }

    private function authorize(User $actor, array $d): void
    {
        $this->source->authorize($actor, $d['source_module'], $d['source_id'],
            $d['warehouse_id'], $d['location_id']);
    }

    private function replay(array $d, string $hash): ?array
    {
        $matches = DB::table('whs_receipts')->useWritePdo()
            ->where('business_key', $d['business_key'])
            ->orWhere('idempotency_key', $d['idempotency_key'])->get();
        if ($matches->isEmpty()) {
            return null;
        }
        $row = $matches->first();
        abort_if($matches->count() !== 1 || $row->payload_hash !== $hash, 409, 'Key conflict');
        return $this->result($row->id, true, $d['request_id']);
    }

    private function result(string $id, bool $replay, string $requestId): array
    {
        $receipt = DB::table('whs_receipts as r')->useWritePdo()
            ->join('whs_receipt_results as result_row', 'result_row.receipt_id', '=', 'r.id')
            ->where('r.id', $id)->first(['r.source_module','r.source_id','r.source_version',
                'r.warehouse_id','r.location_id','r.business_key','r.idempotency_key',
                'result_row.request_id as original_request_id','result_row.source_event_id','result_row.event_id']);
        abort_if(!$receipt, 409, 'Missing confirmation reference');
        $lines = DB::table('whs_receipt_lines')->useWritePdo()->where('receipt_id', $id)
            ->leftJoin('whs_stock_movements as m', 'm.receipt_line_id', '=', 'whs_receipt_lines.id')
            ->orderBy('whs_receipt_lines.source_line_id')
            ->get(['whs_receipt_lines.source_line_id','whs_receipt_lines.sku','whs_receipt_lines.uom','expected_qty','lot','expiry','received_qty','accepted_qty','rejected_qty','reason','m.id as movement_id']);
        return (array) $receipt + ['request_id'=>$requestId, 'receipt_id'=>$id, 'status'=>'confirmed', 'replayed'=>$replay, 'lines'=>$lines->all()];
    }

    private function validate(array $input): array
    {
        $rules = [
            'source_module'=>'required|string|max:40', 'source_id'=>'required|string|max:100',
            'source_version'=>'required|string|max:100', 'warehouse_id'=>'required|string|max:100',
            'location_id'=>'required|string|max:100', 'business_key'=>'required|string|max:160',
            'request_id'=>'required|string|max:160', 'source_event_id'=>'nullable|string|max:160',
            'idempotency_key'=>'required|string|max:160', 'lines'=>'required|array|list|min:1',
        ];
        $line = [
            'source_line_id'=>'required|string|max:100|distinct:strict',
            'received_qty'=>'required', 'accepted_qty'=>'required', 'rejected_qty'=>'required',
            'lot'=>'nullable|string|max:100', 'serial'=>'nullable|string|max:100',
            'expiry'=>'nullable|date_format:Y-m-d', 'reason'=>'nullable|string|max:500',
        ];
        $all = ['receipt'=>'required|array:'.implode(',', array_keys($rules))];
        foreach ($rules as $key=>$rule) {
            $all['receipt.'.$key] = $rule;
        }
        $all['receipt.lines.*'] = 'array:'.implode(',', array_keys($line));
        foreach ($line as $key=>$rule) {
            $all['receipt.lines.*.'.$key] = $rule;
        }
        $d = Validator::make(['receipt'=>$input], $all)->validate()['receipt'];
        foreach ($d['lines'] as &$row) {
            foreach (['received_qty','accepted_qty','rejected_qty'] as $field) {
                abort_unless(is_int($row[$field]) && $row[$field] >= 0, 422,
                    'Only non-negative whole quantities supported pending G0-02');
            }
            abort_if($row['accepted_qty'] > $row['received_qty']
                || $row['received_qty'] - $row['accepted_qty'] !== $row['rejected_qty'],
                422, 'Quantity mismatch');
            abort_if($row['rejected_qty'] && blank($row['reason'] ?? null), 422, 'Missing rejection reason');
            $row += ['lot'=>null,'serial'=>null,'expiry'=>null,'reason'=>null];
            ksort($row);
        }
        unset($row);
        usort($d['lines'], fn($a,$b)=>strcmp($a['source_line_id'], $b['source_line_id']));
        ksort($d);
        return $d;
    }

    private function verifiedLines(array $counts, array $expected): array
    {
        $byId = [];
        foreach ($expected as $item) {
            $id = $item['source_line_id'] ?? null;
            abort_unless(is_string($id) && filled($id) && !isset($byId[$id])
                && is_string($item['sku'] ?? null) && filled($item['sku'])
                && is_string($item['uom'] ?? null) && filled($item['uom'])
                && is_int($item['expected_qty'] ?? null) && $item['expected_qty'] >= 0
                && is_bool($item['lot_required'] ?? null) && is_bool($item['expiry_required'] ?? null)
                && is_bool($item['serial_required'] ?? null), 409, 'Invalid source line');
            $byId[$id] = $item;
        }
        abort_if(count($byId) !== count($counts), 409, 'Partial source mapping pending');
        $verified = [];
        foreach ($counts as $row) {
            $ref = $byId[$row['source_line_id']] ?? null;
            abort_if(!$ref, 409, 'Source line mismatch');
            abort_if($ref['serial_required'] || $row['serial'] !== null, 409, 'Pending G0-01 serial scope');
            abort_if($row['received_qty'] > $ref['expected_qty'], 409, 'Pending G0-03 excess approval');
            if ($row['received_qty'] < $ref['expected_qty']) {
                abort_unless(($ref['shortage_authorized'] ?? false) === true, 409, 'Pending partial receipt identity');
                abort_if(blank($row['reason']), 422, 'Missing shortage reason');
            }
            abort_if($ref['lot_required'] && blank($row['lot']), 422, 'Lot required');
            abort_if($ref['expiry_required'] && !$row['expiry'], 422, 'Expiry required');
            $verified[] = $row + ['sku'=>$ref['sku'], 'uom'=>$ref['uom'], 'expected_qty'=>$ref['expected_qty']];
        }
        return $verified;
    }
}
