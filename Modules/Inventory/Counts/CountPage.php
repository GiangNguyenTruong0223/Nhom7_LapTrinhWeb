<?php

namespace Modules\Inventory\Counts;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CountPage
{
    public function __invoke(Request $request)
    {
        $counts = DB::table('whs_stock_counts')->orderByDesc('snapshot_at')->limit(50)->get();
        $selectedId = $request->query('count');
        $lines = $selectedId
            ? DB::table('whs_stock_count_lines')->where('count_id', $selectedId)->orderBy('sku')->get()
            : collect();
        return response()->view('inventory::counts', [
            'counts' => $counts,
            'lines' => $lines,
            'selectedId' => $selectedId,
        ]);
    }
}
