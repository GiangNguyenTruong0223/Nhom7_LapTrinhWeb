<?php

namespace Modules\Inventory\Returns;

use Illuminate\Http\{JsonResponse, Request};

final class RecordReturnController
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->isJson(), 415);
        abort_unless(app()->bound(ReturnSource::class), 503, 'Pending return source contract and warehouse ACL');
        $result = app(ReturnService::class)->recordReturn($request->user(), $request->json()->all());

        return response()->json($result, $result['replayed'] ? 200 : 201);
    }
}
