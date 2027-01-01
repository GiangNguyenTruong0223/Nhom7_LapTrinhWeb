<?php

namespace Modules\Inventory\Transfers;

use App\Models\User;

interface TransferSource
{
    public function authorizeLeg(User $actor, string $leg, string $warehouseId, string $locationId): void;

    /** @return array{business_key:string,idempotency_key:string}|null */
    public function transferKeys(User $actor, string $transferRef, string $eventId): ?array;

    /**
     * Khóa tồn nguồn theo thứ tự ổn định, kiểm tra khả dụng và từ chối an toàn
     * nếu gặp loại tracking/UoM/policy G0 chưa được cấu hình xác minh.
     */
    public function lockAndVerifyDispatch(User $actor, array $transfer, array $lines): void;

    /**
     * Ghi nhận biến động vào ledger/balance dùng chung của module (nếu đã có trên main),
     * hoặc ném logic pending rõ ràng nếu chưa tích hợp.
     */
    public function applyMovement(
        string $transferId,
        string $leg,
        string $warehouseId,
        string $locationId,
        string $skuId,
        string $qtyDelta,
        string $idempotencyKey,
        string $actorId,
        ?string $referenceMovementId = null
    ): string;
}
