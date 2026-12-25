<?php

namespace Modules\Inventory\Transfers;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class TransferService
{
    public function __construct(private readonly TransferSource $source) {}

    public function dispatch(User $actor, array $input): array
    {
        abort_unless($actor->exists && $actor->can('access Inventory'), 403);

        $d = $this->validateDispatchInput($input);
        $this->assertDifferentLegs($d);
        $this->assertSupportedConfig($d['lines']);

        $this->source->authorizeLeg($actor, 'source', $d['source_warehouse_id'], $d['source_location_id']);
        $this->source->authorizeLeg($actor, 'destination', $d['dest_warehouse_id'], $d['dest_location_id']);

        if (isset($d['source_event_id'])) {
            $keys = $this->source->transferKeys($actor, $d['transfer_ref'], $d['source_event_id']);
            foreach (['business_key', 'idempotency_key'] as $k) {
                $val = $keys[$k] ?? null;
                abort_unless(is_string($val) && filled($val) && mb_strlen($val) <= 160, 409, 'Unresolved transfer identity');
                $d[$k] = $val;
            }
        }

        $payload = $d;
        unset($payload['idempotency_key'], $payload['request_id'], $payload['source_event_id']);
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $d, $hash): array {
            $existing = DB::table('whs_transfers')
                ->where('idempotency_key', $d['idempotency_key'])
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if (!hash_equals((string) $existing->content_hash, $hash)) {
                    throw new HttpException(409, 'Idempotency key reused with different payload.');
                }
                return ['replayed' => true, 'transfer_id' => $existing->id, 'status' => $existing->status];
            }

            // Sắp xếp dòng theo khóa cố định để giảm nguy cơ deadlock khi lock
            $lines = $d['lines'];
            usort($lines, fn(array $a, array $b) => strcmp($a['sku_id'].':'.$a['uom'], $b['sku_id'].':'.$b['uom']));

            $this->source->lockAndVerifyDispatch($actor, $d, $lines);

            $transferId = (string) Str::ulid();
            $now = now();
            $actorId = (string) $actor->getAuthIdentifier();

            DB::table('whs_transfers')->insert([
                'id' => $transferId,
                'transfer_ref' => $d['transfer_ref'],
                'source_warehouse_id' => $d['source_warehouse_id'],
                'source_location_id' => $d['source_location_id'],
                'dest_warehouse_id' => $d['dest_warehouse_id'],
                'dest_location_id' => $d['dest_location_id'],
                'status' => 'in_transit',
                'version' => 1,
                'business_key' => $d['business_key'],
                'idempotency_key' => $d['idempotency_key'],
                'content_hash' => $hash,
                'created_by' => $actorId,
                'dispatched_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $movementIds = [];
            foreach ($lines as $line) {
                $lineId = (string) Str::ulid();
                $qty = $this->formatQty($line['qty']);

                DB::table('whs_transfer_lines')->insert([
                    'id' => $lineId,
                    'transfer_id' => $transferId,
                    'sku_id' => $line['sku_id'],
                    'uom' => $line['uom'],
                    'dispatched_qty' => $qty,
                    'received_qty' => '0.0000',
                    'discrepancy_qty' => '0.0000',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                // Giảm khả dụng ở nguồn & tăng in-transit trong cùng transaction
                $outId = $this->source->applyMovement(
                    $transferId, 'source_out',
                    $d['source_warehouse_id'], $d['source_location_id'],
                    $line['sku_id'], '-'.$qty, $d['idempotency_key'].':'.$lineId, $actorId
                );
                $inTransitId = $this->source->applyMovement(
                    $transferId, 'in_transit_in',
                    'IN_TRANSIT', $transferId,
                    $line['sku_id'], $qty, $d['idempotency_key'].':'.$lineId, $actorId, $outId
                );

                $this->insertMovementRecord($transferId, $lineId, 'source_out', $d['source_warehouse_id'], $d['source_location_id'], $line['sku_id'], '-'.$qty, $d['idempotency_key'], $actorId, $now, $outId);
                $this->insertMovementRecord($transferId, $lineId, 'in_transit_in', 'IN_TRANSIT', $transferId, $line['sku_id'], $qty, $d['idempotency_key'], $actorId, $now, $inTransitId);

                $movementIds[] = ['line_id' => $lineId, 'source_out' => $outId, 'in_transit_in' => $inTransitId];
            }

            return [
                'replayed' => false,
                'transfer_id' => $transferId,
                'status' => 'in_transit',
                'movements' => $movementIds,
            ];
        });
    }

    public function receive(User $actor, string $transferId, array $receivedByLineId, string $idempotencyKey): array
    {
        abort_unless($actor->exists && $actor->can('access Inventory'), 403);

        return DB::transaction(function () use ($actor, $transferId, $receivedByLineId, $idempotencyKey): array {
            $transfer = DB::table('whs_transfers')->where('id', $transferId)->lockForUpdate()->first();
            abort_if($transfer === null, 404, 'Transfer not found.');

            $this->source->authorizeLeg($actor, 'source', $transfer->source_warehouse_id, $transfer->source_location_id);
            $this->source->authorizeLeg($actor, 'destination', $transfer->dest_warehouse_id, $transfer->dest_location_id);

            abort_unless($transfer->status === 'in_transit', 409, 'Transfer is not in_transit.');

            $lines = DB::table('whs_transfer_lines')->where('transfer_id', $transferId)->lockForUpdate()->get();
            $now = now();
            $actorId = (string) $actor->getAuthIdentifier();
            $hasShortage = false;

            foreach ($lines as $line) {
                $recv = (float) ($receivedByLineId[$line->id] ?? 0);
                $disp = (float) $line->dispatched_qty;
                if ($recv < 0 || $recv > $disp) {
                    throw new InvalidArgumentException("Invalid received quantity for line {$line->id}.");
                }

                $discrepancy = max(0.0, $disp - $recv);
                $recvStr = $this->formatQty($recv);
                $discStr = $this->formatQty($discrepancy);

                if ($discrepancy > 0) {
                    $hasShortage = true;
                }

                DB::table('whs_transfer_lines')->where('id', $line->id)->update([
                    'received_qty' => $recvStr,
                    'discrepancy_qty' => $discStr,
                    'reconciliation_status' => $discrepancy > 0 ? 'pending_reconciliation' : null,
                    'updated_at' => $now,
                ]);

                if ($recv > 0) {
                    $outTransit = $this->source->applyMovement(
                        $transferId, 'in_transit_out',
                        'IN_TRANSIT', $transferId,
                        $line->sku_id, '-'.$recvStr, $idempotencyKey.':'.$line->id, $actorId
                    );
                    $destIn = $this->source->applyMovement(
                        $transferId, 'dest_in',
                        $transfer->dest_warehouse_id, $transfer->dest_location_id,
                        $line->sku_id, $recvStr, $idempotencyKey.':'.$line->id, $actorId, $outTransit
                    );

                    $this->insertMovementRecord($transferId, $line->id, 'in_transit_out', 'IN_TRANSIT', $transferId, $line->sku_id, '-'.$recvStr, $idempotencyKey, $actorId, $now, $outTransit);
                    $this->insertMovementRecord($transferId, $line->id, 'dest_in', $transfer->dest_warehouse_id, $transfer->dest_location_id, $line->sku_id, $recvStr, $idempotencyKey, $actorId, $now, $destIn);
                }
            }

            $nextStatus = $hasShortage ? 'partially_received' : 'completed';
            DB::table('whs_transfers')->where('id', $transferId)->update([
                'status' => $nextStatus,
                'version' => ((int) $transfer->version) + 1,
                'completed_at' => $hasShortage ? null : $now,
                'updated_at' => $now,
            ]);

            return ['transfer_id' => $transferId, 'status' => $nextStatus, 'reconciliation_required' => $hasShortage];
        });
    }

    public function cancelAfterDispatch(User $actor, string $transferId, string $reason, string $idempotencyKey): array
    {
        abort_unless($actor->exists && $actor->can('access Inventory'), 403);
        abort_unless(filled($reason), 422, 'Cancellation reason is required.');

        return DB::transaction(function () use ($actor, $transferId, $reason, $idempotencyKey): array {
            $transfer = DB::table('whs_transfers')->where('id', $transferId)->lockForUpdate()->first();
            abort_if($transfer === null, 404, 'Transfer not found.');

            $this->source->authorizeLeg($actor, 'source', $transfer->source_warehouse_id, $transfer->source_location_id);
            $this->source->authorizeLeg($actor, 'destination', $transfer->dest_warehouse_id, $transfer->dest_location_id);

            abort_unless($transfer->status === 'in_transit', 409, 'Only in_transit transfer can be reversed.');

            $lines = DB::table('whs_transfer_lines')->where('transfer_id', $transferId)->lockForUpdate()->get();
            $now = now();
            $actorId = (string) $actor->getAuthIdentifier();

            foreach ($lines as $line) {
                $remaining = (float) $line->dispatched_qty - (float) $line->received_qty;
                if ($remaining <= 0) {
                    continue;
                }
                $remStr = $this->formatQty($remaining);

                $revTransit = $this->source->applyMovement(
                    $transferId, 'reversal_in_transit',
                    'IN_TRANSIT', $transferId,
                    $line->sku_id, '-'.$remStr, $idempotencyKey.':'.$line->id, $actorId
                );
                $revSource = $this->source->applyMovement(
                    $transferId, 'reversal_source',
                    $transfer->source_warehouse_id, $transfer->source_location_id,
                    $line->sku_id, $remStr, $idempotencyKey.':'.$line->id, $actorId, $revTransit
                );

                $this->insertMovementRecord($transferId, $line->id, 'reversal_in_transit', 'IN_TRANSIT', $transferId, $line->sku_id, '-'.$remStr, $idempotencyKey, $actorId, $now, $revTransit);
                $this->insertMovementRecord($transferId, $line->id, 'reversal_source', $transfer->source_warehouse_id, $transfer->source_location_id, $line->sku_id, $remStr, $idempotencyKey, $actorId, $now, $revSource);
            }

            DB::table('whs_transfers')->where('id', $transferId)->update([
                'status' => 'reversed',
                'reason' => $reason,
                'version' => ((int) $transfer->version) + 1,
                'updated_at' => $now,
            ]);

            return ['transfer_id' => $transferId, 'status' => 'reversed'];
        });
    }

    private function validateDispatchInput(array $input): array
    {
        foreach (['transfer_ref', 'source_warehouse_id', 'source_location_id', 'dest_warehouse_id', 'dest_location_id', 'business_key', 'idempotency_key'] as $field) {
            if (!isset($input[$field]) || !is_string($input[$field]) || trim($input[$field]) === '') {
                throw new InvalidArgumentException("Missing or invalid field: {$field}");
            }
        }
        if (empty($input['lines']) || !is_array($input['lines'])) {
            throw new InvalidArgumentException('Transfer requires at least one line.');
        }
        return $input;
    }

    private function assertDifferentLegs(array $d): void
    {
        if ($d['source_warehouse_id'] === $d['dest_warehouse_id']
            && $d['source_location_id'] === $d['dest_location_id']) {
            throw new InvalidArgumentException('Source and destination must differ.');
        }
    }

    private function assertSupportedConfig(array $lines): void
    {
        foreach ($lines as $line) {
            if (!empty($line['serial_no']) || !empty($line['lot_id']) || !empty($line['requires_uom_conversion'])) {
                throw new HttpException(409, 'Pending G0 configuration for serial/lot/UoM conversion.');
            }
            if (!isset($line['qty']) || (float) $line['qty'] <= 0) {
                throw new InvalidArgumentException('Line qty must be positive.');
            }
        }
    }

    private function formatQty(float|string $qty): string
    {
        return number_format((float) $qty, 4, '.', '');
    }

    private function insertMovementRecord(
        string $transferId,
        string $lineId,
        string $leg,
        string $warehouseId,
        string $locationId,
        string $skuId,
        string $qtyDelta,
        string $idempotencyKey,
        string $actorId,
        mixed $recordedAt,
        string $refMovementId
    ): void {
        DB::table('whs_transfer_movements')->insert([
            'id' => (string) Str::ulid(),
            'transfer_id' => $transferId,
            'transfer_line_id' => $lineId,
            'leg' => $leg,
            'warehouse_id' => $warehouseId,
            'location_id' => $locationId,
            'sku_id' => $skuId,
            'qty_delta' => $qtyDelta,
            'idempotency_key' => $idempotencyKey,
            'reference_movement_id' => $refMovementId,
            'performed_by' => $actorId,
            'recorded_at' => $recordedAt,
        ]);
    }
}
