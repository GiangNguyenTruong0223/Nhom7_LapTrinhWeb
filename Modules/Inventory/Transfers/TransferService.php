<?php

namespace Modules\Inventory\Transfers;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class TransferService
{
    public function __construct(private readonly TransferSource $source) {}

    public function dispatch(User $actor, array $input): array
    {
        abort_unless($actor->exists && $actor->can('access Inventory'), 403);

        $d = $this->validateDispatchInput($input);
        $this->assertDifferentLegs($d);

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

        // Chỉ hash trường nghiệp vụ đã chuẩn hóa: đổi thứ tự dòng hay 10/"10" vẫn là cùng payload.
        $payload = array_intersect_key($d, array_flip([
            'transfer_ref', 'source_warehouse_id', 'source_location_id',
            'dest_warehouse_id', 'dest_location_id', 'business_key', 'lines',
        ]));
        ksort($payload);
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        $work = function () use ($actor, $d, $hash): array {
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

            // Dòng đã được sắp theo SKU/UoM để khóa theo thứ tự cố định.
            $lines = $d['lines'];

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
                $qty = (string) $line['qty'];

                DB::table('whs_transfer_lines')->insert([
                    'id' => $lineId,
                    'transfer_id' => $transferId,
                    'sku_id' => $line['sku_id'],
                    'uom' => $line['uom'],
                    'dispatched_qty' => $qty,
                    'received_qty' => 0,
                    'discrepancy_qty' => 0,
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
        };

        try {
            return DB::transaction($work, 3);
        } catch (UniqueConstraintViolationException) {
            // Hai request cùng khóa chạy song song: request thua đọc lại và replay.
            return DB::transaction($work, 3);
        }
    }

    public function receive(User $actor, string $transferId, array $receivedByLineId, string $idempotencyKey): array
    {
        abort_unless($actor->exists && $actor->can('access Inventory'), 403);
        $this->assertActionKey($idempotencyKey);

        abort_if($receivedByLineId === [], 422, 'Received lines are required.');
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

            abort_unless(in_array($transfer->status, ['in_transit', 'partially_received'], true),
                409, 'Transfer has nothing left to receive.');

            $lines = DB::table('whs_transfer_lines')->where('transfer_id', $transferId)->lockForUpdate()->get();
            $now = now();
            $actorId = (string) $actor->getAuthIdentifier();
            $hasShortage = false;

            $unknown = array_diff(array_map('strval', array_keys($normalizedReceived)), $lines->pluck('id')->all());
            abort_if($unknown !== [], 422, 'Unknown transfer line.');

            // Mỗi lần nhận là lượng của riêng đợt đó, không được vượt phần còn in-transit.
            foreach ($lines as $line) {
                $recv = $normalizedReceived[$line->id] ?? 0;
                $disp = (int) $line->dispatched_qty;
                $total = (int) $line->received_qty + $recv;
                if ($total > $disp) {
                    throw new HttpException(422, "Invalid received quantity for line {$line->id}.");
                }

                $discrepancy = $disp - $total;
                $recvStr = (string) $recv;

                if ($discrepancy > 0) {
                    $hasShortage = true;
                }

                DB::table('whs_transfer_lines')->where('id', $line->id)->update([
                    'received_qty' => $total,
                    'discrepancy_qty' => $discrepancy,
                    'reconciliation_status' => $discrepancy > 0
                        ? 'pending_reconciliation'
                        : ($line->reconciliation_status === null ? null : 'resolved'),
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

            $this->storeActionReceipt($transferId, 'receive', $idempotencyKey, $contentHash, $result, $actorId, $now);

            return ['replayed' => false] + $result;
        }, 3);
    }

    /**
     * PENDING: hủy sau xuất chưa chứng minh hàng đã quay về kho nguồn. Chờ nhóm/G0 duyệt bước
     * xác nhận nhận hàng hoàn; trước đó từ chối an toàn, không ghi movement, hàng giữ in-transit.
     */
    public function cancelAfterDispatch(User $actor, string $transferId, string $reason, string $idempotencyKey): never
    {
        abort_unless($actor->exists && $actor->can('access Inventory'), 403);
        abort_unless(filled($reason), 422, 'Cancellation reason is required.');
        $this->assertActionKey($idempotencyKey);

        $transfer = DB::table('whs_transfers')->where('id', $transferId)->first();
        abort_if($transfer === null, 404, 'Transfer not found.');
        $this->source->authorizeLeg($actor, 'source', $transfer->source_warehouse_id, $transfer->source_location_id);
        $this->source->authorizeLeg($actor, 'destination', $transfer->dest_warehouse_id, $transfer->dest_location_id);

        abort(409, 'Pending policy: return-receipt confirmation is not approved; stock remains in transit.');
    }

    private function validateDispatchInput(array $input): array
    {
        $limits = [
            'transfer_ref' => 64, 'source_warehouse_id' => 100, 'source_location_id' => 100,
            'dest_warehouse_id' => 100, 'dest_location_id' => 100,
            'business_key' => 160, 'idempotency_key' => 160,
        ];
        foreach ($limits as $field => $max) {
            $this->assertText($input[$field] ?? null, $field, $max);
        }
        abort_unless(is_array($input['lines'] ?? null) && $input['lines'] !== [], 422, 'Transfer requires at least one line.');

        $lines = [];
        foreach ($input['lines'] as $line) {
            abort_unless(is_array($line), 422, 'Invalid transfer line.');
            if (!empty($line['serial_no']) || !empty($line['lot_id']) || !empty($line['requires_uom_conversion'])) {
                throw new HttpException(409, 'Pending G0 configuration for serial/lot/UoM conversion.');
            }
            $this->assertText($line['sku_id'] ?? null, 'sku_id', 100);
            $this->assertText($line['uom'] ?? null, 'uom', 32);
            $qty = $this->wholeQty($line['qty'] ?? null);
            abort_if($qty === 0, 422, 'Line qty must be positive.');
            // Trùng SKU/UoM làm bước kiểm tra tồn từng dòng bị qua mặt.
            $key = mb_strtolower($line['sku_id'])."\0".mb_strtolower($line['uom']);
            abort_if(isset($lines[$key]), 422, 'Duplicate SKU/UoM line.');
            $lines[$key] = ['sku_id' => $line['sku_id'], 'uom' => $line['uom'], 'qty' => $qty];
        }
        ksort($lines);
        $input['lines'] = array_values($lines);

        return $input;
    }

    private function assertText(mixed $value, string $field, int $max): void
    {
        abort_unless(is_string($value) && trim($value) !== '' && mb_strlen($value) <= $max,
            422, "Missing or invalid field: {$field}");
    }

    /** Ledger dùng BIGINT theo UoM nguồn; số lẻ bị từ chối cho tới khi G0 chốt làm tròn. */
    private function wholeQty(mixed $value): int
    {
        abort_unless((is_int($value) || is_float($value) || is_string($value))
            && preg_match('/^\d{1,15}(\.0{1,4})?$/D', (string) $value) === 1,
            422, 'Quantity must be a non-negative whole number.');

        return (int) $value;
    }

    private function assertDifferentLegs(array $d): void
    {
        if ($d['source_warehouse_id'] === $d['dest_warehouse_id']
            && $d['source_location_id'] === $d['dest_location_id']) {
            throw new HttpException(422, 'Source and destination must differ.');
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

    private function normalizeReceivedMap(array $receivedByLineId): array
    {
        $normalized = [];
        foreach ($receivedByLineId as $lineId => $qty) {
            $normalized[(string) $lineId] = $this->wholeQty($qty);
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
        string $actorId,
        mixed $now
    ): void {
        // Không nuốt lỗi unique: nếu trùng phải rollback cả movement của transaction này.
        DB::table('whs_transfer_actions')->insert([
            'id' => (string) Str::ulid(),
            'transfer_id' => $transferId,
            'action_type' => $actionType,
            'idempotency_key' => $idempotencyKey,
            'content_hash' => $contentHash,
            'response_json' => json_encode($result, JSON_THROW_ON_ERROR),
            'performed_by' => $actorId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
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
