<?php

namespace Modules\Inventory\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ReservationDispatchService
{
    public function availableQty(string $warehouseId, string $locationId, string $sku): int
    {
        $received = (int) DB::table('whs_stock_movements as m')
            ->join('whs_receipt_lines as l', 'l.id', '=', 'm.receipt_line_id')
            ->join('whs_receipts as r', 'r.id', '=', 'l.receipt_id')
            ->where('r.warehouse_id', $warehouseId)
            ->where('r.location_id', $locationId)
            ->where('l.sku', $sku)
            ->sum('m.quantity_delta');

        $dispatched = (int) DB::table('whs_stock_dispatches as d')
            ->join('whs_stock_reservations as res', 'res.id', '=', 'd.reservation_id')
            ->where('res.warehouse_id', $warehouseId)
            ->where('res.location_id', $locationId)
            ->where('res.sku', $sku)
            ->sum('d.dispatched_qty');

        $activeReserved = (int) DB::table('whs_stock_reservations')
            ->where('warehouse_id', $warehouseId)
            ->where('location_id', $locationId)
            ->where('sku', $sku)
            ->whereIn('status', ['active', 'partial'])
            ->selectRaw('COALESCE(SUM(reserved_qty - fulfilled_qty - released_qty), 0) as qty')
            ->value('qty');

        return $received - $dispatched - $activeReserved;
    }

    public function reserve(array $payload): array
    {
        $hash = hash('sha256', json_encode($payload));

        return DB::transaction(function () use ($payload, $hash) {
            $existing = DB::table('whs_stock_reservations')
                ->where('idempotency_key', $payload['idempotency_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->payload_hash !== $hash) {
                    throw new RuntimeException('Idempotency key reused with different payload.');
                }
                return (array) $existing;
            }

            $qty = (int) $payload['qty'];
            if ($qty <= 0) {
                throw new RuntimeException('Reservation quantity must be positive.');
            }

            $available = $this->availableQty($payload['warehouse_id'], $payload['location_id'], $payload['sku']);
            if ($available < $qty) {
                throw new RuntimeException("Insufficient available stock: have {$available}, need {$qty}.");
            }

            $id = (string) Str::uuid();
            $record = [
                'id' => $id,
                'source_module' => $payload['source_module'],
                'source_id' => $payload['source_id'],
                'warehouse_id' => $payload['warehouse_id'],
                'location_id' => $payload['location_id'],
                'sku' => $payload['sku'],
                'uom' => $payload['uom'],
                'reserved_qty' => $qty,
                'fulfilled_qty' => 0,
                'released_qty' => 0,
                'status' => 'active',
                'version' => 1,
                'idempotency_key' => $payload['idempotency_key'],
                'payload_hash' => $hash,
                'created_by' => $payload['created_by'],
                'reserved_at' => now()->toDateTimeString(),
            ];

            DB::table('whs_stock_reservations')->insert($record);

            return $record;
        });
    }

    public function dispatch(string $reservationId, int $dispatchQty, int $expectedVersion, string $idempotencyKey, string $actor): array
    {
        $hash = hash('sha256', json_encode([$reservationId, $dispatchQty, $expectedVersion, $actor]));

        return DB::transaction(function () use ($reservationId, $dispatchQty, $expectedVersion, $idempotencyKey, $actor, $hash) {
            $existing = DB::table('whs_stock_dispatches')
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->payload_hash !== $hash) {
                    throw new RuntimeException('Idempotency key reused with different payload.');
                }
                return (array) $existing;
            }

            $res = DB::table('whs_stock_reservations')
                ->where('id', $reservationId)
                ->lockForUpdate()
                ->first();

            if (!$res) {
                throw new RuntimeException('Reservation not found.');
            }
            if ((int) $res->version !== $expectedVersion) {
                throw new RuntimeException('Version conflict on reservation.');
            }
            if ($dispatchQty <= 0) {
                throw new RuntimeException('Dispatch quantity must be positive.');
            }

            $remaining = (int) $res->reserved_qty - (int) $res->fulfilled_qty - (int) $res->released_qty;
            if ($dispatchQty > $remaining) {
                throw new RuntimeException("Cannot dispatch {$dispatchQty}: only {$remaining} remaining.");
            }

            $dispatchId = (string) Str::uuid();
            $now = now()->toDateTimeString();

            $dispatchRecord = [
                'id' => $dispatchId,
                'reservation_id' => $reservationId,
                'dispatched_qty' => $dispatchQty,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $hash,
                'dispatched_by' => $actor,
                'dispatched_at' => $now,
            ];
            DB::table('whs_stock_dispatches')->insert($dispatchRecord);

            $newFulfilled = (int) $res->fulfilled_qty + $dispatchQty;
            $newStatus = ($newFulfilled + (int) $res->released_qty >= (int) $res->reserved_qty) ? 'fulfilled' : 'partial';

            DB::table('whs_stock_reservations')
                ->where('id', $reservationId)
                ->update([
                    'fulfilled_qty' => $newFulfilled,
                    'status' => $newStatus,
                    'version' => (int) $res->version + 1,
                ]);

            return $dispatchRecord;
        });
    }

    public function release(string $reservationId, int $releaseQty, int $expectedVersion): void
    {
        DB::transaction(function () use ($reservationId, $releaseQty, $expectedVersion) {
            $res = DB::table('whs_stock_reservations')
                ->where('id', $reservationId)
                ->lockForUpdate()
                ->first();

            if (!$res) {
                throw new RuntimeException('Reservation not found.');
            }
            if ((int) $res->version !== $expectedVersion) {
                throw new RuntimeException('Version conflict on reservation.');
            }
            $remaining = (int) $res->reserved_qty - (int) $res->fulfilled_qty - (int) $res->released_qty;
            if ($releaseQty <= 0 || $releaseQty > $remaining) {
                throw new RuntimeException('Invalid release quantity.');
            }

            $newReleased = (int) $res->released_qty + $releaseQty;
            $newStatus = ((int) $res->fulfilled_qty + $newReleased >= (int) $res->reserved_qty) ? 'released' : 'partial';

            DB::table('whs_stock_reservations')
                ->where('id', $reservationId)
                ->update([
                    'released_qty' => $newReleased,
                    'status' => $newStatus,
                    'version' => (int) $res->version + 1,
                ]);
        });
    }
}