<?php

namespace Modules\Inventory\Traceability;

use Illuminate\Http\{JsonResponse, Request};
use Modules\Inventory\Returns\ReturnSource;

final class TraceLotSerialController
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless(app()->bound(ReturnSource::class), 503, 'Pending return source contract and warehouse ACL');
        $result = app(TraceabilityService::class)->trace($request->user(), $request->query());

        return response()->json($result, 200);
    }
}
