<?php

namespace Modules\Inventory\Receipts;

use Illuminate\Http\{Request, JsonResponse};

final class ConfirmReceipt
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->isJson(), 415);
        // No fallback source, demo account or client-supplied authorization.
        abort_unless(app()->bound(ReceiptSource::class), 503, 'Pending source contract and warehouse ACL');
        $result = app(ReceiptService::class)->confirm($request->user(), $request->json()->all());

        return response()->json($result, $result['replayed'] ? 200 : 201);
    }
}
