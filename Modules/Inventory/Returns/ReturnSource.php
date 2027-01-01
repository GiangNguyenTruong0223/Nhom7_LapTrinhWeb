<?php

namespace Modules\Inventory\Returns;

use App\Models\User;

/**
 * Internal port for WHS-MF-05 return authorization, source verification,
 * and cross-module notification. Implementations must enforce record,
 * warehouse and location ACL at the server, even on replay.
 */
interface ReturnSource
{
    public function authorize(User $actor, string $module, string $id, string $warehouse, string $location): void;

    public function authorizeApproval(User $actor, string $warehouse, string $location): void;

    public function authorizeTrace(User $actor, string $warehouse, string $location): void;

    /**
     * Lock and verify the return source and original order (if provided).
     * If the original order or source cannot be verified, return source_verified=false
     * so the return is held in quarantine rather than restocked.
     *
     * @return array{source_verified:bool,original_order_module:?string,original_order_id:?string}
     */
    public function lockForReturn(User $actor, array $reference): array;

    /**
     * Report whether G0 return disposition policy and production stock ledger
     * are confirmed/ready. When false, restock/scrap dispositions remain in
     * pending_ledger state without mutating available stock.
     *
     * @return array{g0_disposition_confirmed:bool,ledger_ready:bool}
     */
    public function policyStatus(): array;

    /**
     * Notify related modules (Sales/POS/Ecommerce/Purchase) after disposition approval.
     * Return true if dispatched, false if pending downstream integration.
     */
    public function notifyReturnProcessed(User $actor, array $returnSummary): bool;
}
