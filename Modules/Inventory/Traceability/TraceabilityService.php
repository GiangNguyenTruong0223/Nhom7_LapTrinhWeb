<?php

namespace Modules\Inventory\Traceability;

use App\Models\User;
use Illuminate\Support\Facades\{DB, Validator};
use Modules\Inventory\Returns\ReturnSource;

final class TraceabilityService
{
    public function __construct(private ReturnSource $source) {}

    public function trace(User $actor, array $input): array
    {
        abort_unless($actor->exists && $actor->can('access Inventory'), 403);

        $d = Validator::make($input, [
            'serial' => 'nullable|string|max:100',
            'lot' => 'nullable|string|max:100',
            'sku' => 'nullable|string|max:100',
            'source_module' => 'nullable|string|max:40',
            'source_id' => 'nullable|string|max:100',
        ])->validate();

        $serial = $d['serial'] ?? null;
        $lot = $d['lot'] ?? null;
        $sku = $d['sku'] ?? null;
        $sourceModule = $d['source_module'] ?? null;
        $sourceId = $d['source_id'] ?? null;

        abort_if(
            blank($serial) && blank($lot) && blank($sourceId),
            422,
            'Provide serial, lot, or source_id to trace'
        );

        $query = DB::table('whs_lot_serial_records');
        if (filled($serial)) {
            $query->where('serial', $serial);
        }
        if (filled($lot)) {
            $query->where('lot', $lot);
        }
        if (filled($sku)) {
            $query->where('sku', $sku);
        }
        if (filled($sourceId)) {
            $eventIds = DB::table('whs_traceability_events')
                ->where('source_id', $sourceId)
                ->when(filled($sourceModule), fn ($q) => $q->where('source_module', $sourceModule))
                ->pluck('lot_serial_id')
                ->unique()
                ->all();
            $query->whereIn('id', $eventIds ?: ['00000000-0000-0000-0000-000000000000']);
        }

        $records = $query->orderBy('created_at')->get();
        $traces = [];

        foreach ($records as $record) {
            $this->source->authorizeTrace($actor, $record->warehouse_id, $record->location_id);

            $originReceipt = null;
            if ($record->receipt_line_id !== null) {
                $originReceipt = DB::table('whs_receipt_lines as l')
                    ->join('whs_receipts as r', 'r.id', '=', 'l.receipt_id')
                    ->where('l.id', $record->receipt_line_id)
                    ->first([
                        'r.id as receipt_id',
                        'r.source_module',
                        'r.source_id',
                        'r.business_key',
                        'r.confirmed_at',
                        'l.source_line_id',
                        'l.accepted_qty',
                        'l.rejected_qty',
                    ]);
            }

            $events = DB::table('whs_traceability_events')
                ->where('lot_serial_id', $record->id)
                ->orderBy('occurred_at')
                ->get([
                    'id',
                    'event_type',
                    'source_module',
                    'source_id',
                    'source_line_id',
                    'warehouse_id',
                    'location_id',
                    'quantity_delta',
                    'stock_bucket',
                    'actor_id',
                    'reason',
                    'occurred_at',
                ]);

            $returns = DB::table('whs_return_lines as rl')
                ->join('whs_returns as ret', 'ret.id', '=', 'rl.return_id')
                ->where('rl.lot_serial_id', $record->id)
                ->orderBy('ret.recorded_at')
                ->get([
                    'ret.id as return_id',
                    'ret.source_module',
                    'ret.source_id',
                    'ret.original_order_module',
                    'ret.original_order_id',
                    'ret.source_verified',
                    'ret.status',
                    'ret.recorded_at',
                    'ret.approved_at',
                    'rl.source_line_id',
                    'rl.returned_qty',
                    'rl.return_reason',
                    'rl.condition',
                    'rl.disposition',
                    'rl.disposition_reason',
                ]);

            $traces[] = [
                'record' => [
                    'id' => $record->id,
                    'sku' => $record->sku,
                    'lot' => $record->lot,
                    'serial' => $record->serial,
                    'uom' => $record->uom,
                    'warehouse_id' => $record->warehouse_id,
                    'location_id' => $record->location_id,
                    'status' => $record->status,
                    'available_qty' => (int) $record->available_qty,
                    'quarantine_qty' => (int) $record->quarantine_qty,
                    'expiry' => $record->expiry,
                    'version' => (int) $record->version,
                ],
                'origin_receipt' => $originReceipt ? (array) $originReceipt : null,
                'events' => $events->all(),
                'returns' => $returns->all(),
            ];
        }

        return [
            'query' => array_filter($d, fn ($v) => filled($v)),
            'count' => count($traces),
            'traces' => $traces,
        ];
    }
}
