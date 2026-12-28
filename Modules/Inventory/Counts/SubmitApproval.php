<?php

namespace Modules\Inventory\Counts;

use Illuminate\Http\Request;

final class SubmitApproval
{
    public function __invoke(Request $request, string $count)
    {
        app(StockCountService::class)->submitApproval(
            $count,
            (string) $request->user()->getKey(),
            fn($ability, $actor) => $request->user()->can($ability)
        );
        return redirect()->route('modules.inventory.counts.index', ['count' => $count]);
    }
}
