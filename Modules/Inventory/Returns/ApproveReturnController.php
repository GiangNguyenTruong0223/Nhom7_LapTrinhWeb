<?php

namespace Modules\Inventory\Returns;

use Illuminate\Http\{JsonResponse, Request};

final class ApproveReturnController
{
    public function __invoke(Request $request, string $returnId): JsonResponse
    {
        abort_unless($request->isJson(), 415);
        abort_unless(app()->bound(ReturnSource::class), 503, 'Pending return source contract and warehouse ACL');
        $result = app(ReturnService::class)->approveDisposition($request->user(), $returnId, $request->json()->all());

        return response()->json($result, 200);
    }
}
