<?php

namespace Modules\Inventory\Counts;

use Illuminate\Http\Request;

final class CreateCount
{
    public function __invoke(Request $request)
    {
        $validated = $request->validate([
            'warehouse_id' => 'required|string|max:100',
            'location_id' => 'nullable|string|max:100',
            'idempotency_key' => 'required|string|max:160',
        ]);
        $count = app(StockCountService::class)->start([
            'warehouse_id' => $validated['warehouse_id'],
            'location_id' => $validated['location_id'] ?? null,
            'created_by' => (string) $request->user()->getKey(),
            'idempotency_key' => $validated['idempotency_key'],
        ], fn($ability, $actor) => $request->user()->can($ability));
        return redirect()->route('modules.inventory.counts.index')->with('count_id', $count['id']);
    }
}
