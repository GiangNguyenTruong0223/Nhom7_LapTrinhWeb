<?php

namespace Modules\Inventory\Counts;

use Illuminate\Http\Request;

final class ApproveCount
{
    public function __invoke(Request $request, string $count)
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
            'idempotency_key' => 'required|string|max:160',
        ]);
        app(StockCountService::class)->approve(
            $count,
            $validated['reason'],
            (string) $request->user()->getKey(),
            $validated['idempotency_key'],
            fn($ability, $actor) => $request->user()->can($ability)
        );
        return redirect()->route('modules.inventory.counts.index', ['count' => $count]);
    }
}
