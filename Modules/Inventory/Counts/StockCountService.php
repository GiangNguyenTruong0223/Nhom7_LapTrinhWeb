<?php

namespace Modules\Inventory\Counts;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final class StockCountService
{
    public function start(array $payload, ?callable $authorizer = null): array
    {
        $this->validateStrings($payload, ['warehouse_id', 'created_by', 'idempotency_key']);
        $normalized = [
            'warehouse_id' => trim($payload['warehouse_id']),
            'location_id' => isset($payload['location_id']) ? trim((string) $payload['location_id']) : null,
            'created_by' => trim($payload['created_by']),
            'idempotency_key' => trim($payload['idempotency_key']),
        ];
        $this->assertAuthorized('count Inventory', $normalized['created_by'], $authorizer);
        $hash = hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($normalized, $hash) {
            $existing = DB::table('whs_stock_counts')
                ->where('idempotency_key', $normalized['idempotency_key'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                abort_if($existing->payload_hash !== $hash, 409, 'Idempotency key conflict');
                return (array) $existing;
            }

            $now = now('UTC');
            $countId = (string) Str::uuid();
            DB::table('whs_stock_counts')->insert([
                'id' => $countId,
                'warehouse_id' => $normalized['warehouse_id'],
                'location_id' => $normalized['location_id'],
                'status' => 'counting',
                'snapshot_at' => $now,
                'cutoff_at' => $now,
                'idempotency_key' => $normalized['idempotency_key'],
                'payload_hash' => $hash,
                'version' => 1,
                'created_by' => $normalized['created_by'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($this->snapshotLines($normalized['warehouse_id'], $normalized['location_id'], $now) as $line) {
                DB::table('whs_stock_count_lines')->insert([
                    'id' => (string) Str::uuid(),
                    'count_id' => $countId,
                    'sku' => $line['sku'],
                    'uom' => $line['uom'],
                    'location_id' => $line['location_id'],
                    'snapshot_qty' => $line['snapshot_qty'],
                    'counted_qty' => null,
                    'recount_qty' => null,
                    'difference_qty' => 0,
                    'recount_required' => false,
                    'status' => 'counting',
                    'version' => 1,
                    'idempotency_key' => hash('sha256', $countId.'|'.$line['sku'].'|'.$line['location_id']),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return (array) DB::table('whs_stock_counts')->where('id', $countId)->first();
        });
    }

    public function submitCount(string $countId, string $lineId, int $countedQty, int $expectedVersion, string $actor, ?callable $authorizer = null): array
    {
        $this->assertPositiveOrZero($countedQty, 'counted_qty');
        $this->assertAuthorized('count Inventory', $actor, $authorizer);

        return DB::transaction(function () use ($countId, $lineId, $countedQty, $expectedVersion) {
            $line = DB::table('whs_stock_count_lines')
                ->where('id', $lineId)
                ->where('count_id', $countId)
                ->lockForUpdate()
                ->first();
            abort_unless($line, 404, 'Count line not found');
            abort_if((int) $line->version !== $expectedVersion, 409, 'Version conflict');
            $counted = $countedQty;
            $difference = $counted - (int) $line->snapshot_qty;

            DB::table('whs_stock_count_lines')->where('id', $lineId)->update([
                'counted_qty' => $counted,
                'recount_qty' => null,
                'difference_qty' => $difference,
                'recount_required' => $difference !== 0,
                'status' => $difference === 0 ? 'pending_approval' : 'pending_recount',
                'version' => $expectedVersion + 1,
                'updated_at' => now('UTC'),
            ]);
            return (array) DB::table('whs_stock_count_lines')->where('id', $lineId)->first();
        });
    }

    public function submitRecount(string $countId, string $lineId, int $recountQty, int $expectedVersion, string $actor, ?callable $authorizer = null): array
    {
        $this->assertPositiveOrZero($recountQty, 'recount_qty');
        $this->assertAuthorized('count Inventory', $actor, $authorizer);

        return DB::transaction(function () use ($countId, $lineId, $recountQty, $expectedVersion) {
            $line = DB::table('whs_stock_count_lines')
                ->where('id', $lineId)
                ->where('count_id', $countId)
                ->lockForUpdate()
                ->first();
            abort_unless($line, 404, 'Count line not found');
            abort_if((int) $line->version !== $expectedVersion, 409, 'Version conflict');

            $difference = $recountQty - (int) $line->snapshot_qty;
            DB::table('whs_stock_count_lines')->where('id', $lineId)->update([
                'recount_qty' => $recountQty,
                'difference_qty' => $difference,
                'recount_required' => false,
                'status' => 'pending_approval',
                'version' => $expectedVersion + 1,
                'updated_at' => now('UTC'),
            ]);
            return (array) DB::table('whs_stock_count_lines')->where('id', $lineId)->first();
        });
    }

    public function submitApproval(string $countId, string $actor, ?callable $authorizer = null): array
    {
        $this->assertAuthorized('count Inventory', $actor, $authorizer);
        return DB::transaction(function () use ($countId) {
            $count = DB::table('whs_stock_counts')->where('id', $countId)->lockForUpdate()->first();
            abort_unless($count, 404, 'Count not found');
            abort_if(!in_array($count->status, ['counting', 'pending_recount'], true), 409, 'Invalid count status');

            $lines = DB::table('whs_stock_count_lines')->where('count_id', $countId)->get();
            abort_if($lines->isEmpty(), 409, 'Count has no lines');
            $uncounted = $lines->contains(fn($line) => $line->counted_qty === null);
            $recount = $lines->contains(fn($line) => $line->recount_required);
            abort_if($uncounted, 409, 'Every count line must be counted');
            abort_if($recount, 409, 'A discrepancy requires recount');

            $pendingMovement = $this->postCutoffMovements($count);
            abort_if($pendingMovement > 0, 409, 'Post-cutoff movements require reconciliation before approval');

            DB::table('whs_stock_counts')->where('id', $countId)->update([
                'status' => 'pending_approval',
                'updated_at' => now('UTC'),
            ]);
            return (array) DB::table('whs_stock_counts')->where('id', $countId)->first();
        });
    }

    public function approve(string $countId, string $reason, string $actor, string $idempotencyKey, ?callable $authorizer = null): array
    {
        $this->validateStrings(['reason' => $reason, 'actor' => $actor, 'idempotency_key' => $idempotencyKey],
            ['reason', 'actor', 'idempotency_key']);
        $this->assertAuthorized('approve Inventory', $actor, $authorizer);
        $hash = hash('sha256', json_encode([$countId, trim($reason), trim($actor)], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($countId, $reason, $actor, $idempotencyKey, $hash) {
            $count = DB::table('whs_stock_counts')->where('id', $countId)->lockForUpdate()->first();
            abort_unless($count, 404, 'Count not found');
            if ($count->status === 'approved') {
                abort_if($count->approval_idempotency_key !== $idempotencyKey
                    || $count->approval_payload_hash !== $hash, 409, 'Adjustment idempotency conflict');
                $adjustments = DB::table('whs_stock_adjustments')
                    ->join('whs_stock_count_lines', 'whs_stock_count_lines.id', '=', 'whs_stock_adjustments.count_line_id')
                    ->where('whs_stock_count_lines.count_id', $countId)
                    ->pluck('whs_stock_adjustments.id')->all();
                return [
                    'count_id' => $countId,
                    'status' => 'approved',
                    'ledger_posted' => false,
                    'adjustment_ids' => $adjustments,
                    'replayed' => true,
                ];
            }
            abort_if($count->status !== 'pending_approval', 409, 'Count is not ready for approval');
            abort_if($this->postCutoffMovements($count) > 0, 409, 'Post-cutoff movements require reconciliation');

            $now = now('UTC');
            $adjustments = [];
            foreach (DB::table('whs_stock_count_lines')->where('count_id', $countId)->lockForUpdate()->get() as $line) {
                $finalQty = $line->recount_qty ?? $line->counted_qty;
                $delta = (int) $finalQty - (int) $line->snapshot_qty;
                if ($delta === 0) {
                    continue;
                }
                $adjustmentId = (string) Str::uuid();
                $movementKey = $idempotencyKey.'|'.$line->id;
                DB::table('whs_stock_adjustments')->insert([
                    'id' => $adjustmentId,
                    'count_line_id' => $line->id,
                    'quantity_delta' => $delta,
                    'reason' => trim($reason),
                    'approved_by' => trim($actor),
                    'idempotency_key' => hash('sha256', $movementKey),
                    'payload_hash' => hash('sha256', json_encode([$line->id, $delta, trim($reason), trim($actor)], JSON_THROW_ON_ERROR)),
                    'ledger_posted' => false,
                    'ledger_movement_id' => null,
                    'posted_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $adjustments[] = $adjustmentId;

                DB::table('whs_stock_count_lines')->where('id', $line->id)->update([
                    'status' => 'approved',
                    'updated_at' => $now,
                ]);
            }

            DB::table('whs_stock_counts')->where('id', $countId)->update([
                'status' => 'approved',
                'approved_by' => trim($actor),
                'approval_reason' => trim($reason),
                'approval_idempotency_key' => trim($idempotencyKey),
                'approval_payload_hash' => $hash,
                'approved_at' => $now,
                'updated_at' => $now,
            ]);

            return [
                'count_id' => $countId,
                'status' => 'approved',
                'ledger_posted' => false,
                'adjustment_ids' => $adjustments,
            ];
        });
    }

    private function snapshotLines(string $warehouseId, ?string $locationId, $snapshotAt): array
    {
        if (!Schema::hasTable('whs_stock_movements') || !Schema::hasTable('whs_receipt_lines')) {
            return [];
        }

        $query = DB::table('whs_stock_movements as m')
            ->join('whs_receipt_lines as l', 'l.id', '=', 'm.receipt_line_id')
            ->join('whs_receipts as r', 'r.id', '=', 'l.receipt_id')
            ->where('r.warehouse_id', $warehouseId)
            ->select('l.sku', 'l.uom', 'r.location_id')
            ->selectRaw('SUM(m.quantity_delta) as snapshot_qty')
            ->groupBy('l.sku', 'l.uom', 'r.location_id');

        if ($locationId !== null) {
            $query->where('r.location_id', $locationId);
        }

        return $query->get()->map(fn($row) => [
            'sku' => (string) $row->sku,
            'uom' => (string) $row->uom,
            'location_id' => $row->location_id ? (string) $row->location_id : null,
            'snapshot_qty' => (int) $row->snapshot_qty,
        ])->all();
    }

    private function postCutoffMovements(object $count): int
    {
        if (!Schema::hasTable('whs_stock_movements') || !Schema::hasTable('whs_receipt_lines')) {
            return 0;
        }

        $query = DB::table('whs_stock_movements as m')
            ->join('whs_receipt_lines as l', 'l.id', '=', 'm.receipt_line_id')
            ->join('whs_receipts as r', 'r.id', '=', 'l.receipt_id')
            ->where('r.warehouse_id', $count->warehouse_id)
            ->where('m.posted_at', '>', $count->cutoff_at);
        if ($count->location_id !== null) {
            $query->where('r.location_id', $count->location_id);
        }
        return $query->count();
    }

    private function validateStrings(array $payload, array $fields): void
    {
        foreach ($fields as $field) {
            $value = $payload[$field] ?? null;
            if (!is_string($value) || trim($value) === '') {
                throw new InvalidArgumentException("Invalid or missing field: {$field}");
            }
            if (strlen(trim($value)) > 160) {
                throw new InvalidArgumentException("Field too long: {$field}");
            }
        }
    }

    private function assertPositiveOrZero(int $value, string $field): void
    {
        if ($value < 0) {
            throw new InvalidArgumentException("$field must be non-negative");
        }
    }

    private function assertAuthorized(string $ability, string $actor, ?callable $authorizer): void
    {
        if (trim($actor) === '') {
            throw new AuthorizationException("Missing actor for $ability");
        }
        if ($authorizer !== null) {
            if (!$authorizer($ability, trim($actor))) {
                throw new AuthorizationException("Unauthorized to perform $ability");
            }
            return;
        }
        throw new AuthorizationException("Authorization callback required for $ability");
    }
}
