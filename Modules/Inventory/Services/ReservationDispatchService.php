<?php

namespace Modules\Inventory\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class ReservationDispatchService
{
    public function availableQty(string $warehouseId, string $locationId, string $sku): int
    {
        $hasDispatchIdCol = Schema::hasColumn('whs_stock_movements', 'dispatch_id');

        $received = (int) DB::table('whs_stock_movements as m')
            ->join('whs_receipt_lines as l', 'l.id', '=', 'm.receipt_line_id')
            ->join('whs_receipts as r', 'r.id', '=', 'l.receipt_id')
            ->where('r.warehouse_id', $warehouseId)
            ->where('r.location_id', $locationId)
            ->where('l.sku', $sku)
            ->sum('m.quantity_delta');

        // Nếu movement đã ghi giảm tồn theo dispatch_id thì không trừ lại bảng whs_stock_dispatches
        $dispatchMovementSum = 0;
        $legacyDispatched = 0;

        if ($hasDispatchIdCol) {
            $dispatchMovementSum = (int) DB::table('whs_stock_movements as m')
                ->join('whs_stock_dispatches as d', 'd.id', '=', 'm.dispatch_id')
                ->join('whs_stock_reservations as res', 'res.id', '=', 'd.reservation_id')
                ->where('res.warehouse_id', $warehouseId)
                ->where('res.location_id', $locationId)
                ->where('res.sku', $sku)
                ->sum('m.quantity_delta');
        } else {
            $legacyDispatched = (int) DB::table('whs_stock_dispatches as d')
                ->join('whs_stock_reservations as res', 'res.id', '=', 'd.reservation_id')
                ->where('res.warehouse_id', $warehouseId)
                ->where('res.location_id', $locationId)
                ->where('res.sku', $sku)
                ->sum('d.dispatched_qty');
        }

        $activeReserved = (int) DB::table('whs_stock_reservations')
            ->where('warehouse_id', $warehouseId)
            ->where('location_id', $locationId)
            ->where('sku', $sku)
            ->whereIn('status', ['active', 'partial'])
            ->selectRaw('COALESCE(SUM(reserved_qty - fulfilled_qty - released_qty), 0) as qty')
            ->value('qty');

        return $received + $dispatchMovementSum - $legacyDispatched - $activeReserved;
    }

    public function reserve(array $payload, ?callable $authorizer = null): array
    {
        $this->validateReservePayload($payload);
        $this->assertAuthorized('reserve', (string) $payload['created_by'], $authorizer);

        $hash = hash('sha256', json_encode($payload));

        return DB::transaction(function () use ($payload, $hash) {
            // 1. Idempotency check (khóa trước nếu đã tồn tại key)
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

            // 2. Khóa đại diện theo (warehouse_id, location_id, sku) để chống race condition trên MySQL
            $lockRows = DB::table('whs_receipt_lines as l')
                ->join('whs_receipts as r', 'r.id', '=', 'l.receipt_id')
                ->where('r.warehouse_id', $payload['warehouse_id'])
                ->where('r.location_id', $payload['location_id'])
                ->where('l.sku', $payload['sku'])
                ->select('l.id')
                ->orderBy('l.id')
                ->lockForUpdate()
                ->get();

            $isEmpty = is_array($lockRows) ? count($lockRows) === 0 : $lockRows->isEmpty();
            if ($isEmpty) {
                throw new RuntimeException('No stock source found for given warehouse, location and sku.');
            }

            $qty = (int) $payload['qty'];
            $available = $this->availableQty($payload['warehouse_id'], $payload['location_id'], $payload['sku']);
            if ($available < $qty) {
                throw new RuntimeException("Insufficient available stock: have {$available}, need {$qty}.");
            }

            $id = (string) Str::uuid();
            $record = [
                'id' => $id,
                'source_module' => trim((string) $payload['source_module']),
                'source_id' => trim((string) $payload['source_id']),
                'warehouse_id' => trim((string) $payload['warehouse_id']),
                'location_id' => trim((string) $payload['location_id']),
                'sku' => trim((string) $payload['sku']),
                'uom' => trim((string) $payload['uom']),
                'reserved_qty' => $qty,
                'fulfilled_qty' => 0,
                'released_qty' => 0,
                'status' => 'active',
                'version' => 1,
                'idempotency_key' => trim((string) $payload['idempotency_key']),
                'payload_hash' => $hash,
                'created_by' => trim((string) $payload['created_by']),
                'reserved_at' => now()->toDateTimeString(),
            ];

            DB::table('whs_stock_reservations')->insert($record);

            return $record;
        });
    }

    public function dispatch(
        string $reservationId,
        int $dispatchQty,
        int $expectedVersion,
        string $idempotencyKey,
        string $actor,
        ?callable $authorizer = null
    ): array {
        $this->assertNonEmptyString($reservationId, 'reservation_id');
        $this->assertNonEmptyString($idempotencyKey, 'idempotency_key');
        $this->assertNonEmptyString($actor, 'actor');
        $this->assertPositiveInt($dispatchQty, 'dispatch_qty');
        $this->assertPositiveInt($expectedVersion, 'expected_version');
        $this->assertAuthorized('dispatch', $actor, $authorizer);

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

            // Ghi sổ cái chung (giảm tồn đúng 1 lần) vào whs_stock_movements trong cùng transaction
            if (Schema::hasColumn('whs_stock_movements', 'dispatch_id')) {
                DB::table('whs_stock_movements')->insert([
                    'id' => (string) Str::uuid(),
                    'receipt_line_id' => null,
                    'dispatch_id' => $dispatchId,
                    'quantity_delta' => -$dispatchQty,
                    'created_at' => $now,
                ]);
            }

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

    public function release(
        string $reservationId,
        int $releaseQty,
        int $expectedVersion,
        string $actor = 'system',
        ?callable $authorizer = null
    ): void {
        $this->assertNonEmptyString($reservationId, 'reservation_id');
        $this->assertNonEmptyString($actor, 'actor');
        $this->assertPositiveInt($releaseQty, 'release_qty');
        $this->assertPositiveInt($expectedVersion, 'expected_version');
        $this->assertAuthorized('release', $actor, $authorizer);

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
            if ($releaseQty > $remaining) {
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

    private function validateReservePayload(array $payload): void
    {
        $requiredStrings = [
            'source_module',
            'source_id',
            'warehouse_id',
            'location_id',
            'sku',
            'uom',
            'idempotency_key',
            'created_by',
        ];

        foreach ($requiredStrings as $field) {
            if (!isset($payload[$field]) || !is_string($payload[$field]) || trim($payload[$field]) === '') {
                throw new InvalidArgumentException("Invalid or missing required field: {$field}.");
            }
        }

        if (!isset($payload['qty']) || !is_numeric($payload['qty']) || (int) $payload['qty'] <= 0 || (string) (int) $payload['qty'] !== (string) $payload['qty']) {
            throw new InvalidArgumentException('Reservation quantity must be a positive integer.');
        }
    }

    private function assertPositiveInt(int $value, string $field): void
    {
        if ($value <= 0) {
            throw new InvalidArgumentException("{$field} must be a positive integer.");
        }
    }

    private function assertNonEmptyString(string $value, string $field): void
    {
        if (trim($value) === '') {
            throw new InvalidArgumentException("{$field} must be a non-empty string.");
        }
    }

    private function assertAuthorized(string $action, string $actor, ?callable $authorizer): void
    {
        if ($authorizer !== null && !$authorizer($action, $actor)) {
            throw new RuntimeException("Unauthorized to perform {$action} as {$actor}.");
        }
    }
}