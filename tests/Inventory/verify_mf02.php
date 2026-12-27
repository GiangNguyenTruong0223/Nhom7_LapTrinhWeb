<?php

namespace Modules\Inventory\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class ReservationDispatchService
{
    public function availableQty(string $warehouseId, string $locationId, string $sku): int
    {
        $hasDispatchIdCol = Schema::hasColumn('whs_stock_movements', 'dispatch_id');
        $hasResWarehouseCol = Schema::hasColumn('whs_stock_reservations', 'warehouse_id');
        $hasResLocationCol = Schema::hasColumn('whs_stock_reservations', 'location_id');
        $hasResSkuCol = Schema::hasColumn('whs_stock_reservations', 'sku');

        $receivedQuery = DB::table('whs_stock_movements as m')
            ->join('whs_receipt_lines as l', 'l.id', '=', 'm.receipt_line_id')
            ->join('whs_receipts as r', 'r.id', '=', 'l.receipt_id')
            ->where('r.warehouse_id', $warehouseId)
            ->where('l.sku', $sku);

        if ($locationId !== '' && Schema::hasColumn('whs_receipts', 'location_id')) {
            $receivedQuery->where('r.location_id', $locationId);
        }

        $received = (int) $receivedQuery->sum('m.quantity_delta');

        // Nếu movement đã ghi giảm tồn theo dispatch_id thì không trừ lại bảng whs_stock_dispatches
        $dispatchMovementSum = 0;
        $legacyDispatched = 0;

        if ($hasDispatchIdCol) {
            $dispatchQuery = DB::table('whs_stock_movements as m')
                ->join('whs_stock_dispatches as d', 'd.id', '=', 'm.dispatch_id')
                ->join('whs_stock_reservations as res', 'res.id', '=', 'd.reservation_id');

            if ($hasResWarehouseCol) {
                $dispatchQuery->where('res.warehouse_id', $warehouseId);
            }
            if ($locationId !== '' && $hasResLocationCol) {
                $dispatchQuery->where('res.location_id', $locationId);
            }
            if ($hasResSkuCol) {
                $dispatchQuery->where('res.sku', $sku);
            }

            $dispatchMovementSum = (int) $dispatchQuery->sum('m.quantity_delta');
        } else {
            $legacyQuery = DB::table('whs_stock_dispatches as d')
                ->join('whs_stock_reservations as res', 'res.id', '=', 'd.reservation_id');

            if ($hasResWarehouseCol) {
                $legacyQuery->where('res.warehouse_id', $warehouseId);
            }
            if ($locationId !== '' && $hasResLocationCol) {
                $legacyQuery->where('res.location_id', $locationId);
            }
            if ($hasResSkuCol) {
                $legacyQuery->where('res.sku', $sku);
            }

            $legacyDispatched = (int) $legacyQuery->sum('d.dispatched_qty');
        }

        $activeReservedQuery = DB::table('whs_stock_reservations')
            ->whereIn('status', ['active', 'partial']);

        if ($hasResWarehouseCol) {
            $activeReservedQuery->where('warehouse_id', $warehouseId);
        }
        if ($locationId !== '' && $hasResLocationCol) {
            $activeReservedQuery->where('location_id', $locationId);
        }
        if ($hasResSkuCol) {
            $activeReservedQuery->where('sku', $sku);
        }

        $activeReserved = (int) $activeReservedQuery
            ->selectRaw('COALESCE(SUM(reserved_qty - fulfilled_qty - released_qty), 0) as qty')
            ->value('qty');

        return $received + $dispatchMovementSum - $legacyDispatched - $activeReserved;
    }

    public function reserve(array $payload, ?callable $authorizer = null): array
    {
        $this->validateReservePayload($payload);

        $normalized = [
            'source_module' => trim($payload['source_module']),
            'source_id' => trim($payload['source_id']),
            'warehouse_id' => trim($payload['warehouse_id']),
            'location_id' => trim($payload['location_id']),
            'sku' => trim($payload['sku']),
            'uom' => trim($payload['uom']),
            'qty' => $this->parseStrictPositiveInt($payload['qty'], 'qty'),
            'idempotency_key' => trim($payload['idempotency_key']),
            'created_by' => trim($payload['created_by']),
        ];

        $this->assertAuthorized('reserve', $normalized['created_by'], $authorizer);

        $hash = hash('sha256', json_encode($normalized));

        return DB::transaction(function () use ($normalized, $hash) {
            $driver = DB::connection()->getDriverName();

            // 1. Idempotency check (khóa nếu đã tồn tại key)
            $existingQuery = DB::table('whs_stock_reservations')
                ->where('idempotency_key', $normalized['idempotency_key']);
            if ($driver !== 'sqlite') {
                $existingQuery->lockForUpdate();
            }
            $existing = $existingQuery->first();

            if ($existing) {
                if ($existing->payload_hash !== $hash) {
                    throw new RuntimeException('Idempotency key reused with different payload.');
                }
                return (array) $existing;
            }

            // 2. Khóa đại diện theo (warehouse_id, location_id, sku) để chống race condition trên MySQL
            $lockQuery = DB::table('whs_receipt_lines as l')
                ->join('whs_receipts as r', 'r.id', '=', 'l.receipt_id')
                ->where('r.warehouse_id', $normalized['warehouse_id'])
                ->where('l.sku', $normalized['sku'])
                ->select('l.id')
                ->orderBy('l.id');

            if ($normalized['location_id'] !== '' && Schema::hasColumn('whs_receipts', 'location_id')) {
                $lockQuery->where('r.location_id', $normalized['location_id']);
            }

            if ($driver !== 'sqlite') {
                $lockQuery->lockForUpdate();
            }

            $lockRows = $lockQuery->get();
            $isEmpty = is_array($lockRows) ? count($lockRows) === 0 : $lockRows->isEmpty();
            if ($isEmpty) {
                throw new RuntimeException('No stock source found for given warehouse, location and sku.');
            }

            $qty = $normalized['qty'];
            $available = $this->availableQty(
                $normalized['warehouse_id'],
                $normalized['location_id'],
                $normalized['sku']
            );
            if ($available < $qty) {
                throw new RuntimeException("Insufficient available stock: have {$available}, need {$qty}.");
            }

            $id = (string) Str::uuid();
            $record = [
                'id' => $id,
                'source_module' => $normalized['source_module'],
                'source_id' => $normalized['source_id'],
                'warehouse_id' => $normalized['warehouse_id'],
                'location_id' => $normalized['location_id'],
                'sku' => $normalized['sku'],
                'uom' => $normalized['uom'],
                'reserved_qty' => $qty,
                'fulfilled_qty' => 0,
                'released_qty' => 0,
                'status' => 'active',
                'version' => 1,
                'idempotency_key' => $normalized['idempotency_key'],
                'payload_hash' => $hash,
                'created_by' => $normalized['created_by'],
                'reserved_at' => now()->toDateTimeString(),
            ];

            $resCols = Schema::getColumnListing('whs_stock_reservations');
            $record = array_intersect_key($record, array_flip($resCols));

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

        $normalizedReservationId = trim($reservationId);
        $normalizedIdempotencyKey = trim($idempotencyKey);
        $normalizedActor = trim($actor);

        $hash = hash('sha256', json_encode([
            $normalizedReservationId,
            $dispatchQty,
            $expectedVersion,
            $normalizedActor,
        ]));

        return DB::transaction(function () use (
            $normalizedReservationId,
            $dispatchQty,
            $expectedVersion,
            $normalizedIdempotencyKey,
            $normalizedActor,
            $hash
        ) {
            $driver = DB::connection()->getDriverName();

            $existingQuery = DB::table('whs_stock_dispatches')
                ->where('idempotency_key', $normalizedIdempotencyKey);
            if ($driver !== 'sqlite') {
                $existingQuery->lockForUpdate();
            }
            $existing = $existingQuery->first();

            if ($existing) {
                if ($existing->payload_hash !== $hash) {
                    throw new RuntimeException('Idempotency key reused with different payload.');
                }
                return (array) $existing;
            }

            $resQuery = DB::table('whs_stock_reservations')
                ->where('id', $normalizedReservationId);
            if ($driver !== 'sqlite') {
                $resQuery->lockForUpdate();
            }
            $res = $resQuery->first();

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
                'reservation_id' => $normalizedReservationId,
                'dispatched_qty' => $dispatchQty,
                'idempotency_key' => $normalizedIdempotencyKey,
                'payload_hash' => $hash,
                'dispatched_by' => $normalizedActor,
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
            $newStatus = ($newFulfilled + (int) $res->released_qty >= (int) $res->reserved_qty)
                ? 'fulfilled'
                : 'partial';

            DB::table('whs_stock_reservations')
                ->where('id', $normalizedReservationId)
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

        $normalizedReservationId = trim($reservationId);

        DB::transaction(function () use ($normalizedReservationId, $releaseQty, $expectedVersion) {
            $driver = DB::connection()->getDriverName();

            $resQuery = DB::table('whs_stock_reservations')
                ->where('id', $normalizedReservationId);
            if ($driver !== 'sqlite') {
                $resQuery->lockForUpdate();
            }
            $res = $resQuery->first();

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
            $newStatus = ((int) $res->fulfilled_qty + $newReleased >= (int) $res->reserved_qty)
                ? 'released'
                : 'partial';

            DB::table('whs_stock_reservations')
                ->where('id', $normalizedReservationId)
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
            $value = $payload[$field] ?? null;
            if (!is_string($value) || trim($value) === '') {
                throw new InvalidArgumentException("Invalid or missing required field: {$field}.");
            }
        }

        $this->parseStrictPositiveInt($payload['qty'] ?? null, 'qty');
    }

    private function parseStrictPositiveInt(mixed $value, string $field): int
    {
        if (is_int($value)) {
            if ($value <= 0) {
                throw new InvalidArgumentException("{$field} must be a positive integer.");
            }
            return $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if (preg_match('/^[1-9][0-9]*$/', $trimmed) === 1) {
                return (int) $trimmed;
            }
        }

        throw new InvalidArgumentException("{$field} must be a positive integer.");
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
        $normalizedActor = trim($actor);
        if ($normalizedActor === '') {
            throw new AuthorizationException("Missing actor for {$action}.");
        }

        if ($authorizer !== null) {
            if (!$authorizer($action, $normalizedActor)) {
                throw new AuthorizationException("Unauthorized to perform {$action} as {$normalizedActor}.");
            }
            return;
        }

        if (Gate::has($action)) {
            if (!Gate::allows($action)) {
                throw new AuthorizationException("Unauthorized to perform {$action} as {$normalizedActor}.");
            }
            return;
        }

        if (!Auth::check()) {
            throw new AuthorizationException("Authorization guard required for {$action}.");
        }
    }
}