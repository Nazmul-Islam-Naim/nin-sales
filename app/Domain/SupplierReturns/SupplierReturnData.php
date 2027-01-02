<?php

namespace App\Domain\SupplierReturns;

final readonly class SupplierReturnData
{
    /** @param list<array{purchase_item_id:int, quantity:string}> $items quantity in the purchased unit */
    public function __construct(
        public int $purchaseId,
        public array $items,
        public ?string $reason = null,
        public string $date = '',
        public ?string $idempotencyToken = null,
    ) {}
}
