<?php

namespace Modules\Inventory\Counts;

use Illuminate\Http\Request;

final class SubmitCount
{
    public function __invoke(Request $request, string $count)
    {
        $validated = $request->validate([
            'line_id' => 'required|uuid',
            'counted_qty' => 'required|integer|min:0',
            'version' => 'required|integer|min:1',
        ]);
        app(StockCountService::class)->submitCount(
            $count,
            $validated['line_id'],
            (int) $validated['counted_qty'],
            (int) $validated['version'],
            (string) $request->user()->getKey(),
            fn($ability, $actor) => $request->user()->can($ability)
        );
        return redirect()->route('modules.inventory.counts.index', ['count' => $count]);
    }
}
