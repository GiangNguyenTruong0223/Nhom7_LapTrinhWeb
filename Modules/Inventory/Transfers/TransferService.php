<?php

namespace Modules\Inventory\Transfers;

use App\Models\User;
use Illuminate\Database\QueryException;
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

            abort_if(DB::table('whs_transfers')->where('business_key', $d['business_key'])->exists(),
                409, 'Business key already used by another transfer.');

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
                    $line['sku_id'], '-'.$qty, $this->lineKey($d['idempotency_key'], $lineId), $actorId
                );
                $inTransitId = $this->source->applyMovement(
                    $transferId, 'in_transit_in',
                    'IN_TRANSIT', $transferId,
                    $line['sku_id'], $qty, $this->lineKey($d['idempotency_key'], $lineId), $actorId, $outId
                );

                $this->insertMovementRecord($transferId, $lineId, 'source_out', $d['source_warehouse_id'], $d['source_location_id'], $line['sku_id'], '-'.$qty, $this->lineKey($d['idempotency_key'], $lineId), $actorId, $now, $outId);
                $this->insertMovementRecord($transferId, $lineId, 'in_transit_in', 'IN_TRANSIT', $transferId, $line['sku_id'], $qty, $this->lineKey($d['idempotency_key'], $lineId), $actorId, $now, $inTransitId);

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
        $this->assertActionKey($idempotencyKey);

        $normalizedReceived = $this->normalizeReceivedMap($receivedByLineId);
        $contentHash = $this->hashActionPayload('receive', [
            'transfer_id' => $transferId,
            'received_by_line_id' => $normalizedReceived,
        ]);

        return DB::transaction(function () use ($actor, $transferId, $normalizedReceived, $idempotencyKey, $contentHash): array {
            $transfer = DB::table('whs_transfers')->where('id', $transferId)->lockForUpdate()->first();
            abort_if($transfer === null, 404, 'Transfer not found.');

            $this->source->authorizeLeg($actor, 'source', $transfer->source_warehouse_id, $transfer->source_location_id);
            $this->source->authorizeLeg($actor, 'destination', $transfer->dest_warehouse_id, $transfer->dest_location_id);

            if ($replayed = $this->findReplayAction($transferId, 'receive', $idempotencyKey, $contentHash)) {
                return $replayed;
            }

            abort_unless($transfer->status === 'in_transit', 409, 'Transfer is not in_transit.');

            $lines = DB::table('whs_transfer_lines')->where('transfer_id', $transferId)->lockForUpdate()->get();
            $now = now();
            $actorId = (string) $actor->getAuthIdentifier();
            $hasShortage = false;

            $unknown = array_diff(array_map('strval', array_keys($normalizedReceived)), $lines->pluck('id')->all());
            abort_if($unknown !== [], 422, 'Unknown transfer line.');

            foreach ($lines as $line) {
                $recv = (float) ($normalizedReceived[$line->id] ?? 0);
                $disp = (float) $line->dispatched_qty;
                if ($recv < 0 || $recv > $disp) {
                    throw new HttpException(422, "Invalid received quantity for line {$line->id}.");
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
                        $line->sku_id, '-'.$recvStr, $this->lineKey($idempotencyKey, $line->id), $actorId
                    );
                    $destIn = $this->source->applyMovement(
                        $transferId, 'dest_in',
                        $transfer->dest_warehouse_id, $transfer->dest_location_id,
                        $line->sku_id, $recvStr, $this->lineKey($idempotencyKey, $line->id), $actorId, $outTransit
                    );

                    $this->insertMovementRecord($transferId, $line->id, 'in_transit_out', 'IN_TRANSIT', $transferId, $line->sku_id, '-'.$recvStr, $this->lineKey($idempotencyKey, $line->id), $actorId, $now, $outTransit);
                    $this->insertMovementRecord($transferId, $line->id, 'dest_in', $transfer->dest_warehouse_id, $transfer->dest_location_id, $line->sku_id, $recvStr, $this->lineKey($idempotencyKey, $line->id), $actorId, $now, $destIn);
                }
            }

            $nextStatus = $hasShortage ? 'partially_received' : 'completed';
            DB::table('whs_transfers')->where('id', $transferId)->update([
                'status' => $nextStatus,
                'version' => ((int) $transfer->version) + 1,
                'completed_at' => $hasShortage ? null : $now,
                'updated_at' => $now,
            ]);

            $result = [
                'transfer_id' => $transferId,
                'status' => $nextStatus,
                'reconciliation_required' => $hasShortage,
            ];

            $this->storeActionReceipt($transferId, 'receive', $idempotencyKey, $contentHash, $result, $now);

            return ['replayed' => false] + $result;
        });
    }

    public function cancelAfterDispatch(User $actor, string $transferId, string $reason, string $idempotencyKey): array
    {
        abort_unless($actor->exists && $actor->can('access Inventory'), 403);
        abort_unless(filled($reason), 422, 'Cancellation reason is required.');
        $this->assertActionKey($idempotencyKey);

        $normalizedReason = trim($reason);
        $contentHash = $this->hashActionPayload('cancel_after_dispatch', [
            'transfer_id' => $transferId,
            'reason' => $normalizedReason,
        ]);

        return DB::transaction(function () use ($actor, $transferId, $normalizedReason, $idempotencyKey, $contentHash): array {
            $transfer = DB::table('whs_transfers')->where('id', $transferId)->lockForUpdate()->first();
            abort_if($transfer === null, 404, 'Transfer not found.');

            $this->source->authorizeLeg($actor, 'source', $transfer->source_warehouse_id, $transfer->source_location_id);
            $this->source->authorizeLeg($actor, 'destination', $transfer->dest_warehouse_id, $transfer->dest_location_id);

            if ($replayed = $this->findReplayAction($transferId, 'cancel_after_dispatch', $idempotencyKey, $contentHash)) {
                return $replayed;
            }

            // Nhận một phần: chỉ hoàn phần còn in-transit, hàng đã nhận ở lại kho đích.
            abort_unless(in_array($transfer->status, ['in_transit', 'partially_received'], true),
                409, 'Only in_transit or partially_received transfer can be reversed.');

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
                    $line->sku_id, '-'.$remStr, $this->lineKey($idempotencyKey, $line->id), $actorId
                );
                $revSource = $this->source->applyMovement(
                    $transferId, 'reversal_source',
                    $transfer->source_warehouse_id, $transfer->source_location_id,
                    $line->sku_id, $remStr, $this->lineKey($idempotencyKey, $line->id), $actorId, $revTransit
                );

                // discrepancy_qty giữ nguyên để truy vết; chỉ đóng việc đối soát.
                if ($line->reconciliation_status === 'pending_reconciliation') {
                    DB::table('whs_transfer_lines')->where('id', $line->id)->update([
                        'reconciliation_status' => 'resolved',
                        'updated_at' => $now,
                    ]);
                }

                $this->insertMovementRecord($transferId, $line->id, 'reversal_in_transit', 'IN_TRANSIT', $transferId, $line->sku_id, '-'.$remStr, $this->lineKey($idempotencyKey, $line->id), $actorId, $now, $revTransit);
                $this->insertMovementRecord($transferId, $line->id, 'reversal_source', $transfer->source_warehouse_id, $transfer->source_location_id, $line->sku_id, $remStr, $this->lineKey($idempotencyKey, $line->id), $actorId, $now, $revSource);
            }

            DB::table('whs_transfers')->where('id', $transferId)->update([
                'status' => 'reversed',
                'reason' => $normalizedReason,
                'version' => ((int) $transfer->version) + 1,
                'updated_at' => $now,
            ]);

            $result = ['transfer_id' => $transferId, 'status' => 'reversed'];

            $this->storeActionReceipt($transferId, 'cancel_after_dispatch', $idempotencyKey, $contentHash, $result, $now);

            return ['replayed' => false] + $result;
        });
    }

    private function validateDispatchInput(array $input): array
    {
        foreach (['transfer_ref', 'source_warehouse_id', 'source_location_id', 'dest_warehouse_id', 'dest_location_id', 'business_key', 'idempotency_key'] as $field) {
            if (!isset($input[$field]) || !is_string($input[$field]) || trim($input[$field]) === '') {
                throw new InvalidArgumentException("Missing or invalid field: {$field}");
            }
        }
        foreach (['business_key', 'idempotency_key'] as $field) {
            abort_if(mb_strlen($input[$field]) > 160, 422, "{$field} is too long.");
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

    private function assertActionKey(string $key): void
    {
        abort_unless(trim($key) !== '' && mb_strlen($key) <= 160, 422, 'Idempotency key must be 1-160 characters.');
    }

    /** Khóa riêng cho từng dòng, dài cố định 64 ký tự nên không vượt cột 160. */
    private function lineKey(string $key, string $lineId): string
    {
        return hash('sha256', $key.':'.$lineId);
    }

    private function formatQty(float|string $qty): string
    {
        return number_format((float) $qty, 4, '.', '');
    }

    private function normalizeReceivedMap(array $receivedByLineId): array
    {
        $normalized = [];
        foreach ($receivedByLineId as $lineId => $qty) {
            abort_unless(is_numeric($qty), 422, 'Received quantity must be numeric.');
            $normalized[(string) $lineId] = $this->formatQty((float) $qty);
        }
        ksort($normalized);

        return $normalized;
    }

    private function hashActionPayload(string $actionType, array $payload): string
    {
        return hash('sha256', json_encode([
            'action_type' => $actionType,
            'payload' => $payload,
        ], JSON_THROW_ON_ERROR));
    }

    private function findReplayAction(
        string $transferId,
        string $actionType,
        string $idempotencyKey,
        string $contentHash
    ): ?array {
        $existing = DB::table('whs_transfer_actions')
            ->where('transfer_id', $transferId)
            ->where('action_type', $actionType)
            ->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()
            ->first();

        if ($existing === null) {
            return null;
        }

        if (!hash_equals((string) $existing->content_hash, $contentHash)) {
            throw new HttpException(409, 'Idempotency key reused with different payload.');
        }

        $decoded = json_decode((string) $existing->response_json, true, 512, JSON_THROW_ON_ERROR);

        return ['replayed' => true] + (is_array($decoded) ? $decoded : []);
    }

    private function storeActionReceipt(
        string $transferId,
        string $actionType,
        string $idempotencyKey,
        string $contentHash,
        array $result,
        mixed $now
    ): void {
        $encoded = json_encode($result, JSON_THROW_ON_ERROR);

        try {
            DB::table('whs_transfer_actions')->insert([
                'id' => (string) Str::ulid(),
                'transfer_id' => $transferId,
                'action_type' => $actionType,
                'idempotency_key' => $idempotencyKey,
                'content_hash' => $contentHash,
                'response_json' => $encoded,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (QueryException $e) {
            $replayed = $this->findReplayAction($transferId, $actionType, $idempotencyKey, $contentHash);
            if ($replayed !== null) {
                return;
            }
            throw $e;
        }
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
