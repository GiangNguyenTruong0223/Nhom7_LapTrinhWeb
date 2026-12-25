<?php

namespace Modules\Inventory\Receipts;

use App\Models\User;

/**
 * Internal port, not a Purchase API. Implementations must enforce record,
 * warehouse and location ACL, even on replay. Never trust client quantities.
 */
interface ReceiptSource
{
    public function authorize(User $actor, string $module, string $id, string $warehouse, string $location): void;

    /**
     * source_event_id is a correlation reference, not a globally unique key.
     * Resolve the authenticated source event to the SAME durable key pair for
     * every retry, including after confirmation. Never derive these keys from
     * client keys, counts or request ID. Distinguish separate deliveries.
     * Return null if the contract cannot establish an unambiguous identity.
     * @return array{business_key:string,idempotency_key:string}|null
     */
    public function confirmationKeys(User $actor, string $module, string $sourceId, string $eventId): ?array;

    /**
     * Called inside the write transaction. Lock the authorized source and
     * verify receivability, version, scope, business key and remaining amount.
     * Reject unsupported policy, tracking modes and ambiguous partial receipts.
     * Return the canonical record, with exactly the lines to be confirmed.
     * @return array{source_module:string,source_id:string,source_version:string,
     * warehouse_id:string,location_id:string,business_key:string,
     * lines:list<array{source_line_id:string,sku:string,uom:string,expected_qty:int,
     * lot_required:bool,expiry_required:bool,serial_required:bool,shortage_authorized?:bool}>}
     */
    public function lockForReceipt(User $actor, array $reference): array;
}
