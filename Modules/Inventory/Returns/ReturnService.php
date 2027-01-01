<?php

namespace Modules\Inventory\Returns;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Support\Str;

final class ReturnService
{
    public function __construct(private ReturnSource $source) {}

    public function recordReturn(User $actor, array $input): array
    {
        abort_unless($actor->exists && $actor->can('access Inventory'), 403);
        $d = $this->validateReturn($input);
        $payload = $d;
        unset($payload['idempotency_key'], $payload['request_id']);
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($actor, $d, $hash, $payload) {
                $this->source->authorize(
                    $actor,
                    $d['source_module'],
                    $d['source_id'],
                    $d['warehouse_id'],
                    $d['location_id']
                );
                if ($prior = $this->replayRecord($d, $hash)) {
                    return $prior;
                }

                $reference = $payload;
                unset($reference['lines']);
                $verification = $this->source->lockForReturn($actor, $reference);
                $sourceVerified = (bool) ($verification['source_verified'] ?? false);

                $id = (string) Str::uuid();
                $time = now('UTC');
                $today = $time->toDateString();

                DB::table('whs_returns')->insert([
                    'id' => $id,
                    'source_module' => $d['source_module'],
                    'source_id' => $d['source_id'],
                    'original_order_module' => $verification['original_order_module'] ?? $d['original_order_module'],
                    'original_order_id' => $verification['original_order_id'] ?? $d['original_order_id'],
                    'source_verified' => $sourceVerified,
                    'warehouse_id' => $d['warehouse_id'],
                    'location_id' => $d['location_id'],
                    'business_key' => $d['business_key'],
                    'idempotency_key' => $d['idempotency_key'],
                    'payload_hash' => $hash,
                    'status' => 'pending_inspection',
                    'version' => 1,
                    'recorded_by' => (string) $actor->getKey(),
                    'recorded_at' => $time,
                    'ledger_status' => 'pending',
                    'notification_status' => 'pending',
                ]);

                foreach ($d['lines'] as $line) {
                    $lotSerialId = $this->upsertQuarantineLotSerial(
                        $line,
                        $d['warehouse_id'],
                        $d['location_id'],
                        $time
                    );

                    $condition = $line['condition'];
                    if (!$sourceVerified) {
                        $condition = 'unverified';
                    } elseif ($line['expiry'] !== null && $line['expiry'] <= $today && $condition === 'good') {
                        $condition = 'expired';
                    }

                    DB::table('whs_return_lines')->insert([
                        'id' => (string) Str::uuid(),
                        'return_id' => $id,
                        'source_line_id' => $line['source_line_id'],
                        'lot_serial_id' => $lotSerialId,
                        'sku' => $line['sku'],
                        'uom' => $line['uom'],
                        'returned_qty' => $line['returned_qty'],
                        'lot' => $line['lot'],
                        'serial' => $line['serial'],
                        'expiry' => $line['expiry'],
                        'return_reason' => $line['return_reason'],
                        'condition' => $condition,
                        'disposition' => 'pending',
                        'disposition_reason' => null,
                    ]);

                    DB::table('whs_traceability_events')->insert([
                        'id' => (string) Str::uuid(),
                        'lot_serial_id' => $lotSerialId,
                        'event_type' => 'return_received',
                        'source_module' => $d['source_module'],
                        'source_id' => $d['source_id'],
                        'source_line_id' => $line['source_line_id'],
                        'warehouse_id' => $d['warehouse_id'],
                        'location_id' => $d['location_id'],
                        'quantity_delta' => $line['returned_qty'],
                        'stock_bucket' => 'quarantine',
                        'actor_id' => (string) $actor->getKey(),
                        'reason' => $line['return_reason'],
                        'occurred_at' => $time,
                    ]);
                }

                DB::table('whs_return_audit_logs')->insert([
                    'id' => (string) Str::uuid(),
                    'return_id' => $id,
                    'action' => 'return_recorded',
                    'before_status' => null,
                    'after_status' => 'pending_inspection',
                    'actor_id' => (string) $actor->getKey(),
                    'reason' => $sourceVerified ? 'Verified return recorded to quarantine' : 'Unverified source held in quarantine',
                    'created_at' => $time,
                ]);

                return $this->result($id, false, $d['request_id']);
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            $this->source->authorize(
                $actor,
                $d['source_module'],
                $d['source_id'],
                $d['warehouse_id'],
                $d['location_id']
            );
            return $this->replayRecord($d, $hash) ?? throw $error;
        }
    }

    public function approveDisposition(User $actor, string $returnId, array $input): array
    {
        abort_unless($actor->exists && $actor->can('access Inventory'), 403);
        $d = $this->validateApproval($input);
        $payload = [
            'return_id' => $returnId,
            'version' => $d['version'],
            'dispositions' => $d['dispositions'],
        ];
        $approvalHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $returnId, $d, $approvalHash) {
            $return = DB::table('whs_returns')->useWritePdo()
                ->where('id', $returnId)
                ->lockForUpdate()
                ->first();
            abort_if(!$return, 404, 'Return not found');

            $this->source->authorizeApproval($actor, $return->warehouse_id, $return->location_id);

            if ($return->approval_idempotency_key === $d['idempotency_key']) {
                abort_if($return->approval_payload_hash !== $approvalHash, 409, 'Key conflict');
                return $this->result($returnId, true, $d['request_id']);
            }

            abort_if(
                $return->status !== 'pending_inspection' || (int) $return->version !== $d['version'],
                409,
                'Return version or status conflict'
            );

            $lines = DB::table('whs_return_lines')->useWritePdo()
                ->where('return_id', $returnId)
                ->get()
                ->keyBy('source_line_id');
            abort_if($lines->count() !== count($d['dispositions']), 422, 'Disposition line mismatch');

            $time = now('UTC');
            $today = $time->toDateString();
            $policy = $this->source->policyStatus();
            $canPostLedger = (bool) ($policy['g0_disposition_confirmed'] ?? false)
                && (bool) ($policy['ledger_ready'] ?? false);

            $needsLedger = false;
            foreach ($d['dispositions'] as $disp) {
                $line = $lines->get($disp['source_line_id']);
                abort_if(!$line, 422, 'Unknown return line');
                if ($disp['disposition'] !== 'quarantine') {
                    $needsLedger = true;
                }
                $this->applyLineDisposition($actor, $return, $line, $disp, $today, $time, $canPostLedger);
            }

            $pendingLedger = $needsLedger && !$canPostLedger;
            $nextReturnStatus = $pendingLedger ? 'pending_ledger' : 'approved';
            $nextLedgerStatus = !$needsLedger ? 'not_required' : ($pendingLedger ? 'pending' : 'posted');

            $summary = [
                'return_id' => $returnId,
                'source_module' => $return->source_module,
                'source_id' => $return->source_id,
                'original_order_module' => $return->original_order_module,
                'original_order_id' => $return->original_order_id,
                'status' => $nextReturnStatus,
                'ledger_status' => $nextLedgerStatus,
                'dispositions' => $d['dispositions'],
            ];
            $notified = $pendingLedger ? false : $this->source->notifyReturnProcessed($actor, $summary);

            DB::table('whs_returns')->where('id', $returnId)->update([
                'status' => $nextReturnStatus,
                'version' => (int) $return->version + 1,
                'approved_by' => (string) $actor->getKey(),
                'approved_at' => $time,
                'approval_idempotency_key' => $d['idempotency_key'],
                'approval_payload_hash' => $approvalHash,
                'ledger_status' => $nextLedgerStatus,
                'notification_status' => $notified ? 'dispatched' : 'pending',
            ]);

            DB::table('whs_return_audit_logs')->insert([
                'id' => (string) Str::uuid(),
                'return_id' => $returnId,
                'action' => $pendingLedger ? 'disposition_pending_ledger' : 'disposition_approved',
                'before_status' => $return->status,
                'after_status' => $nextReturnStatus,
                'actor_id' => (string) $actor->getKey(),
                'reason' => $pendingLedger
                    ? 'Disposition recorded; stock posting pending G0/ledger confirmation'
                    : 'Approved return disposition classification',
                'created_at' => $time,
            ]);

            return $this->result($returnId, false, $d['request_id']);
        }, 3);
    }

    /**
     * WHS-AC-05: Quarantined or scrapped stock MUST NOT be allocatable for sales/issue,
     * even when physical quantity exists in quarantine.
     */
    public function canAllocateForIssue(
        string $sku,
        string $warehouseId,
        string $locationId,
        ?string $lot = null,
        ?string $serial = null
    ): int {
        $query = DB::table('whs_lot_serial_records')
            ->where('sku', $sku)
            ->where('warehouse_id', $warehouseId)
            ->where('location_id', $locationId)
            ->where('status', 'available');

        if ($lot !== null) {
            $query->where('lot', $lot);
        }
        if ($serial !== null) {
            $query->where('serial', $serial);
        }

        return (int) $query->sum('available_qty');
    }

    private function applyLineDisposition(
        User $actor,
        object $return,
        object $line,
        array $disp,
        string $today,
        \DateTimeInterface $time,
        bool $canPostLedger
    ): void {
        $choice = $disp['disposition'];
        if ($choice === 'restock') {
            abort_if(!$return->source_verified, 422, 'Unverified source cannot be restocked');
            abort_if(
                $line->condition === 'expired' || ($line->expiry !== null && $line->expiry <= $today),
                422,
                'Expired item cannot be restocked to available'
            );
            abort_if($line->condition === 'defective', 422, 'Defective item cannot be restocked to available');
        }

        $lotSerial = DB::table('whs_lot_serial_records')->useWritePdo()
            ->where('id', $line->lot_serial_id)
            ->lockForUpdate()
            ->first();
        abort_if(!$lotSerial, 409, 'Missing lot/serial record');

        $qty = (int) $line->returned_qty;
        abort_if((int) $lotSerial->quarantine_qty < $qty, 409, 'Insufficient quarantine balance');

        $newQuarantine = (int) $lotSerial->quarantine_qty - $qty;
        $newAvailable = (int) $lotSerial->available_qty;

        if ($choice === 'quarantine') {
            $newQuarantine = (int) $lotSerial->quarantine_qty;
            $newStatus = $newAvailable > 0 ? 'available' : 'quarantine';
            $eventType = 'return_quarantined';
            $bucket = 'quarantine';
            $delta = 0;
        } elseif (!$canPostLedger) {
            // Keep stock held in quarantine until G0 disposition policy & production ledger are ready.
            $newQuarantine = (int) $lotSerial->quarantine_qty;
            $newStatus = $newAvailable > 0 ? 'available' : 'quarantine';
            $eventType = $choice === 'restock' ? 'return_restock_pending_ledger' : 'return_scrap_pending_ledger';
            $bucket = 'quarantine';
            $delta = 0;
        } elseif ($choice === 'restock') {
            $newAvailable += $qty;
            $newStatus = 'available';
            $eventType = 'return_restocked';
            $bucket = 'available';
            $delta = $qty;
        } else {
            $newStatus = $newAvailable > 0 ? 'available' : 'scrapped';
            $eventType = 'return_scrapped';
            $bucket = 'scrapped';
            $delta = -$qty;
        }

        DB::table('whs_lot_serial_records')->where('id', $lotSerial->id)->update([
            'available_qty' => $newAvailable,
            'quarantine_qty' => $newQuarantine,
            'status' => $newStatus,
            'version' => (int) $lotSerial->version + 1,
            'updated_at' => $time,
        ]);

        DB::table('whs_return_lines')->where('id', $line->id)->update([
            'disposition' => $choice,
            'disposition_reason' => $disp['reason'],
        ]);

        DB::table('whs_traceability_events')->insert([
            'id' => (string) Str::uuid(),
            'lot_serial_id' => $lotSerial->id,
            'event_type' => $eventType,
            'source_module' => $return->source_module,
            'source_id' => $return->source_id,
            'source_line_id' => $line->source_line_id,
            'warehouse_id' => $return->warehouse_id,
            'location_id' => $return->location_id,
            'quantity_delta' => $delta,
            'stock_bucket' => $bucket,
            'actor_id' => (string) $actor->getKey(),
            'reason' => $disp['reason'],
            'occurred_at' => $time,
        ]);
    }

    private function upsertQuarantineLotSerial(
        array $line,
        string $warehouseId,
        string $locationId,
        \DateTimeInterface $time
    ): string {
        $query = DB::table('whs_lot_serial_records')->useWritePdo()
            ->where('sku', $line['sku'])
            ->where('warehouse_id', $warehouseId)
            ->where('location_id', $locationId);

        if ($line['serial'] !== null) {
            $query->where('serial', $line['serial']);
        } else {
            $query->where('lot', $line['lot'])->whereNull('serial');
        }

        $existing = $query->lockForUpdate()->first();
        if ($existing) {
            $newQuarantine = (int) $existing->quarantine_qty + $line['returned_qty'];
            DB::table('whs_lot_serial_records')->where('id', $existing->id)->update([
                'quarantine_qty' => $newQuarantine,
                'status' => (int) $existing->available_qty > 0 ? 'available' : 'quarantine',
                'version' => (int) $existing->version + 1,
                'updated_at' => $time,
            ]);
            return $existing->id;
        }

        $id = (string) Str::uuid();
        DB::table('whs_lot_serial_records')->insert([
            'id' => $id,
            'sku' => $line['sku'],
            'lot' => $line['lot'],
            'serial' => $line['serial'],
            'uom' => $line['uom'],
            'warehouse_id' => $warehouseId,
            'location_id' => $locationId,
            'status' => 'quarantine',
            'available_qty' => 0,
            'quarantine_qty' => $line['returned_qty'],
            'expiry' => $line['expiry'],
            'receipt_line_id' => null,
            'version' => 1,
            'created_at' => $time,
            'updated_at' => $time,
        ]);
        return $id;
    }

    private function replayRecord(array $d, string $hash): ?array
    {
        $matches = DB::table('whs_returns')->useWritePdo()
            ->where('business_key', $d['business_key'])
            ->orWhere('idempotency_key', $d['idempotency_key'])
            ->get();
        if ($matches->isEmpty()) {
            return null;
        }
        $row = $matches->first();
        abort_if($matches->count() !== 1 || $row->payload_hash !== $hash, 409, 'Key conflict');
        return $this->result($row->id, true, $d['request_id']);
    }

    private function result(string $id, bool $replay, string $requestId): array
    {
        $return = DB::table('whs_returns')->useWritePdo()->where('id', $id)->first();
        abort_if(!$return, 409, 'Missing return reference');
        $lines = DB::table('whs_return_lines')->useWritePdo()
            ->where('return_id', $id)
            ->orderBy('source_line_id')
            ->get([
                'source_line_id', 'lot_serial_id', 'sku', 'uom', 'returned_qty',
                'lot', 'serial', 'expiry', 'return_reason', 'condition',
                'disposition', 'disposition_reason',
            ]);

        return [
            'return_id' => $id,
            'request_id' => $requestId,
            'source_module' => $return->source_module,
            'source_id' => $return->source_id,
            'original_order_module' => $return->original_order_module,
            'original_order_id' => $return->original_order_id,
            'source_verified' => (bool) $return->source_verified,
            'warehouse_id' => $return->warehouse_id,
            'location_id' => $return->location_id,
            'business_key' => $return->business_key,
            'idempotency_key' => $return->idempotency_key,
            'status' => $return->status,
            'version' => (int) $return->version,
            'ledger_status' => $return->ledger_status,
            'notification_status' => $return->notification_status,
            'replayed' => $replay,
            'lines' => $lines->all(),
        ];
    }

    private function validateReturn(array $input): array
    {
        $rules = [
            'source_module' => 'required|string|max:40',
            'source_id' => 'required|string|max:100',
            'original_order_module' => 'nullable|string|max:40',
            'original_order_id' => 'nullable|string|max:100',
            'warehouse_id' => 'required|string|max:100',
            'location_id' => 'required|string|max:100',
            'business_key' => 'required|string|max:160',
            'request_id' => 'required|string|max:160',
            'idempotency_key' => 'required|string|max:160',
            'lines' => 'required|array|list|min:1',
        ];
        $lineRules = [
            'source_line_id' => 'required|string|max:100|distinct:strict',
            'sku' => 'required|string|max:100',
            'uom' => 'required|string|max:32',
            'returned_qty' => 'required',
            'lot' => 'nullable|string|max:100',
            'serial' => 'nullable|string|max:100',
            'expiry' => 'nullable|date_format:Y-m-d',
            'return_reason' => 'required|string|max:500',
            'condition' => 'required|string|in:good,defective,expired,unverified',
        ];

        $all = ['ret' => 'required|array:' . implode(',', array_keys($rules))];
        foreach ($rules as $key => $rule) {
            $all['ret.' . $key] = $rule;
        }
        $all['ret.lines.*'] = 'array:' . implode(',', array_keys($lineRules));
        foreach ($lineRules as $key => $rule) {
            $all['ret.lines.*.' . $key] = $rule;
        }

        $d = Validator::make(['ret' => $input], $all)->validate()['ret'];
        $d += ['original_order_module' => null, 'original_order_id' => null];
        foreach ($d['lines'] as &$row) {
            abort_unless(
                is_int($row['returned_qty']) && $row['returned_qty'] > 0,
                422,
                'Returned quantity must be a positive integer'
            );
            $row += ['lot' => null, 'serial' => null, 'expiry' => null];
            abort_if(
                blank($row['lot']) && blank($row['serial']),
                422,
                'Lot or serial is required for WHS-MF-05 traceability'
            );
            ksort($row);
        }
        unset($row);
        usort($d['lines'], fn ($a, $b) => strcmp($a['source_line_id'], $b['source_line_id']));
        ksort($d);
        return $d;
    }

    private function validateApproval(array $input): array
    {
        $rules = [
            'version' => 'required|integer|min:1',
            'request_id' => 'required|string|max:160',
            'idempotency_key' => 'required|string|max:160',
            'dispositions' => 'required|array|list|min:1',
        ];
        $dispRules = [
            'source_line_id' => 'required|string|max:100|distinct:strict',
            'disposition' => 'required|string|in:restock,quarantine,scrap',
            'reason' => 'required|string|max:500',
        ];

        $all = ['app' => 'required|array:' . implode(',', array_keys($rules))];
        foreach ($rules as $key => $rule) {
            $all['app.' . $key] = $rule;
        }
        $all['app.dispositions.*'] = 'array:' . implode(',', array_keys($dispRules));
        foreach ($dispRules as $key => $rule) {
            $all['app.dispositions.*.' . $key] = $rule;
        }

        $d = Validator::make(['app' => $input], $all)->validate()['app'];
        foreach ($d['dispositions'] as &$disp) {
            ksort($disp);
        }
        unset($disp);
        usort($d['dispositions'], fn ($a, $b) => strcmp($a['source_line_id'], $b['source_line_id']));
        ksort($d);
        return $d;
    }
}
