<?php

namespace Modules\Inventory\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Inventory\Services\Concerns\HasDriverSafePrimaryKey;
use RuntimeException;

class ReservationDispatchService
{
    use HasDriverSafePrimaryKey;

    public function availableQty(string $warehouseId, string $locationId, string $sku): int
    {
        $hasDispatchIdCol = Schema::hasColumn('whs_stock_movements', 'dispatch_id');
        $hasReceiptLocationCol = Schema::hasColumn('whs_receipts', 'location_id');
        $hasResWarehouseCol = Schema::hasColumn('whs_stock_reservations', 'warehouse_id');
        $hasResLocationCol = Schema::hasColumn('whs_stock_reservations', 'location_id');
        $hasResSkuCol = Schema::hasColumn('whs_stock_reservations', 'sku');

        $receivedQuery = DB::table('whs_stock_movements as m')
            ->join('whs_receipt_lines as l', 'l.id', '=', 'm.receipt_line_id')
            ->join('whs_receipts as r', 'r.id', '=', 'l.receipt_id')
            ->where('r.warehouse_id', $warehouseId)
            ->where('l.sku', $sku);

        if ($locationId !== '' && $hasReceiptLocationCol) {
            $receivedQuery->where('r.location_id', $locationId);
        }

        $received = (int) $receivedQuery->sum('m.quantity_delta');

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

            $existingQuery = DB::table('whs_stock_reservations')
                ->where('idempotency_key', $normalized['idempotency_key']);
            if ($driver !== 'sqlite') {
                $existingQuery->lockForUpdate();
            }
            $existing = $existingQuery->first();

            if ($existing) {
                $existingHash = $existing->payload_hash ?? null;
                if (
                    Schema::hasColumn('whs_stock_reservations', 'payload_hash')
                    && is_string($existingHash)
                    && $existingHash !== ''
                    && $existingHash !== $hash
                ) {
                    throw new RuntimeException('Idempotency key reused with different payload.');
                }
                return (array) $existing;
            }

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
            $productId = $this->resolveProductIdForTable(
                'whs_stock_reservations',
                $normalized['sku'],
                $driver
            );

            $record = [
                'id' => $id,
                'source_module' => $normalized['source_module'],
                'source_id' => $normalized['source_id'],
                'warehouse_id' => $this->normalizeWarehouseIdForTable('whs_stock_reservations', $normalized['warehouse_id'], $driver),
                'location_id' => $normalized['location_id'],
                'sku' => $normalized['sku'],
                'product_id' => $productId,
                'uom' => $normalized['uom'],
                'quantity' => $qty,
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

            return $this->insertAndHydrateId(
                'whs_stock_reservations',
                $record,
                $id,
                'reservation_code'
            );
        });
    }

    private function normalizeWarehouseIdForTable(string $table, string $warehouseId, string $driver): int|string
    {
        if (is_numeric($warehouseId) && preg_match('/^[0-9]+$/', $warehouseId) === 1) {
            return (int) $warehouseId;
        }

        if (!Schema::hasColumn($table, 'warehouse_id')) {
            return $warehouseId;
        }

        if ($driver === 'mysql') {
            $col = DB::selectOne("SHOW COLUMNS FROM `{$table}` WHERE Field = 'warehouse_id'");
            if ($col && isset($col->Type) && preg_match('/int|decimal|float|double/i', (string) $col->Type) === 1) {
                if (Schema::hasTable('whs_warehouses')) {
                    $codeCol = Schema::hasColumn('whs_warehouses', 'code')
                        ? 'code'
                        : (Schema::hasColumn('whs_warehouses', 'warehouse_code') ? 'warehouse_code' : null);
                    if ($codeCol !== null) {
                        $foundId = DB::table('whs_warehouses')->where($codeCol, $warehouseId)->value('id');
                        if ($foundId !== null && is_numeric($foundId)) {
                            return (int) $foundId;
                        }
                    }
                }
                return 1;
            }
        }

        return $warehouseId;
    }

    private function resolveProductIdForTable(string $table, string $sku, string $driver): int|string|null
    {
        if (!Schema::hasColumn($table, 'product_id')) {
            return null;
        }

        foreach (['products', 'whs_products', 'catalog_products'] as $prodTable) {
            if (!Schema::hasTable($prodTable)) {
                continue;
            }
            $codeCol = Schema::hasColumn($prodTable, 'sku')
                ? 'sku'
                : (Schema::hasColumn($prodTable, 'code') ? 'code' : null);
            if ($codeCol !== null) {
                $found = DB::table($prodTable)->where($codeCol, $sku)->value('id');
                if ($found !== null) {
                    return is_numeric($found) ? (int) $found : (string) $found;
                }
            }
        }

        if ($driver === 'mysql') {
            $col = DB::selectOne("SHOW COLUMNS FROM `{$table}` WHERE Field = 'product_id'");
            if ($col && isset($col->Type) && preg_match('/int|decimal|float|double/i', (string) $col->Type) === 1) {
                return 1;
            }
        }

        return $sku;
    }

    private function movementReceiptLineHasUniqueConstraint(string $driver): bool
    {
        if ($driver === 'sqlite') {
            foreach (DB::select("PRAGMA index_list(`whs_stock_movements`)") as $idx) {
                if ((int) ($idx->unique ?? 0) !== 1) {
                    continue;
                }
                $idxName = (string) ($idx->name ?? '');
                if ($idxName === '') {
                    continue;
                }
                $cols = DB::select("PRAGMA index_info(`{$idxName}`)");
                if (count($cols) === 1 && (($cols[0]->name ?? null) === 'receipt_line_id')) {
                    return true;
                }
            }
            return false;
        }

        if ($driver === 'mysql') {
            $rows = DB::select("SHOW INDEX FROM `whs_stock_movements` WHERE Column_name = 'receipt_line_id' AND Non_unique = 0");
            foreach ($rows as $row) {
                $keyName = (string) ($row->Key_name ?? '');
                if ($keyName === '') {
                    continue;
                }
                $sameKeyRows = DB::select("SHOW INDEX FROM `whs_stock_movements` WHERE Key_name = ?", [$keyName]);
                if (count($sameKeyRows) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    private function resolveMovementReceiptLineId(object $reservation, string $driver): int|string|null
    {
        if (!Schema::hasColumn('whs_stock_movements', 'receipt_line_id')) {
            return null;
        }

        $isNullable = true;
        if ($driver === 'sqlite') {
            foreach (DB::select("PRAGMA table_info(`whs_stock_movements`)") as $col) {
                if (($col->name ?? null) === 'receipt_line_id') {
                    $isNullable = (int) ($col->notnull ?? 0) === 0;
                    break;
                }
            }
        } elseif ($driver === 'mysql') {
            $col = DB::selectOne("SHOW COLUMNS FROM `whs_stock_movements` WHERE Field = 'receipt_line_id'");
            if ($col && isset($col->Null)) {
                $isNullable = strtoupper((string) $col->Null) === 'YES';
            }
        }

        if ($isNullable) {
            return null;
        }

        $hasSingleUnique = $this->movementReceiptLineHasUniqueConstraint($driver);
        $usedIds = $hasSingleUnique
            ? DB::table('whs_stock_movements')->whereNotNull('receipt_line_id')->pluck('receipt_line_id')->all()
            : [];

        if (Schema::hasTable('whs_receipt_lines')) {
            $query = DB::table('whs_receipt_lines as l');
            if (Schema::hasTable('whs_receipts')) {
                $query->join('whs_receipts as r', 'r.id', '=', 'l.receipt_id');
                if (isset($reservation->warehouse_id) && Schema::hasColumn('whs_receipts', 'warehouse_id')) {
                    $query->where('r.warehouse_id', $reservation->warehouse_id);
                }
                if (isset($reservation->location_id) && $reservation->location_id !== '' && Schema::hasColumn('whs_receipts', 'location_id')) {
                    $query->where('r.location_id', $reservation->location_id);
                }
            }
            if (isset($reservation->sku) && Schema::hasColumn('whs_receipt_lines', 'sku')) {
                $query->where('l.sku', $reservation->sku);
            }
            if ($hasSingleUnique && $usedIds !== []) {
                $query->whereNotIn('l.id', $usedIds);
            }

            $lineId = $query->orderBy('l.id')->value('l.id');
            if ($lineId !== null) {
                return is_numeric($lineId) ? (int) $lineId : (string) $lineId;
            }

            $fallbackQuery = DB::table('whs_receipt_lines');
            if ($hasSingleUnique && $usedIds !== []) {
                $fallbackQuery->whereNotIn('id', $usedIds);
            }
            $fallbackId = $fallbackQuery->orderBy('id')->value('id');
            if ($fallbackId !== null) {
                return is_numeric($fallbackId) ? (int) $fallbackId : (string) $fallbackId;
            }
        }

        return null;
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
                $existingHash = $existing->payload_hash ?? null;
                if (
                    Schema::hasColumn('whs_stock_dispatches', 'payload_hash')
                    && is_string($existingHash)
                    && $existingHash !== ''
                    && $existingHash !== $hash
                ) {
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

            $rawWarehouseId = isset($res->warehouse_id) ? (string) $res->warehouse_id : '1';
            $warehouseId = $this->normalizeWarehouseIdForTable('whs_stock_dispatches', $rawWarehouseId, $driver);
            $sku = isset($res->sku) ? (string) $res->sku : '';
            $productId = isset($res->product_id) && $res->product_id !== null
                ? $res->product_id
                : ($sku !== '' ? $this->resolveProductIdForTable('whs_stock_dispatches', $sku, $driver) : null);

            $dispatchRecord = [
                'id' => $dispatchId,
                'reservation_id' => $normalizedReservationId,
                'warehouse_id' => $warehouseId,
                'location_id' => $res->location_id ?? null,
                'sku' => $sku !== '' ? $sku : null,
                'product_id' => $productId,
                'uom' => $res->uom ?? 'EA',
                'quantity' => $dispatchQty,
                'dispatched_qty' => $dispatchQty,
                'version' => $expectedVersion,
                'idempotency_key' => $normalizedIdempotencyKey,
                'payload_hash' => $hash,
                'dispatched_by' => $normalizedActor,
                'dispatched_at' => $now,
            ];

            $dispatchRecord = $this->insertAndHydrateId(
                'whs_stock_dispatches',
                $dispatchRecord,
                $dispatchId,
                'dispatch_code'
            );

            if (Schema::hasColumn('whs_stock_movements', 'dispatch_id')) {
                $movementDispatchId = $dispatchRecord['id'];
                if ($driver === 'mysql' && is_numeric($movementDispatchId)) {
                    $movementDispatchId = (int) $movementDispatchId;
                }

                $movementRecord = [];
                if (Schema::hasColumn('whs_stock_movements', 'id')) {
                    $movementRecord['id'] = (string) Str::uuid();
                }
                if (Schema::hasColumn('whs_stock_movements', 'receipt_line_id')) {
                    $receiptLineId = $this->resolveMovementReceiptLineId($res, $driver);
                    if ($receiptLineId !== null) {
                        $movementRecord['receipt_line_id'] = $receiptLineId;
                    }
                }
                $movementRecord['dispatch_id'] = $movementDispatchId;
                if (Schema::hasColumn('whs_stock_movements', 'quantity_delta')) {
                    $movementRecord['quantity_delta'] = -$dispatchQty;
                }
                if (Schema::hasColumn('whs_stock_movements', 'movement_type')) {
                    $movementRecord['movement_type'] = 'OUT';
                }
                if (Schema::hasColumn('whs_stock_movements', 'posted_at')) {
                    $movementRecord['posted_at'] = $now;
                }
                if (Schema::hasColumn('whs_stock_movements', 'created_at')) {
                    $movementRecord['created_at'] = $now;
                }
                if (Schema::hasColumn('whs_stock_movements', 'updated_at')) {
                    $movementRecord['updated_at'] = $now;
                }

                DB::table('whs_stock_movements')->insert($movementRecord);
            }

            $newFulfilled = (int) $res->fulfilled_qty + $dispatchQty;
            $newStatus = ($newFulfilled + (int) $res->released_qty >= (int) $res->reserved_qty)
                ? 'fulfilled'
                : 'partial';

            $updateData = [
                'fulfilled_qty' => $newFulfilled,
                'status' => $newStatus,
            ];
            if (Schema::hasColumn('whs_stock_reservations', 'version')) {
                $updateData['version'] = (int) $res->version + 1;
            }
            if (Schema::hasColumn('whs_stock_reservations', 'updated_at')) {
                $updateData['updated_at'] = $now;
            }

            DB::table('whs_stock_reservations')
                ->where('id', $normalizedReservationId)
                ->update($updateData);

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

            $updateData = [
                'released_qty' => $newReleased,
                'status' => $newStatus,
            ];
            if (Schema::hasColumn('whs_stock_reservations', 'version')) {
                $updateData['version'] = (int) $res->version + 1;
            }
            if (Schema::hasColumn('whs_stock_reservations', 'updated_at')) {
                $updateData['updated_at'] = now()->toDateTimeString();
            }

            DB::table('whs_stock_reservations')
                ->where('id', $normalizedReservationId)
                ->update($updateData);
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