<?php

namespace App\Domain\CreditNotes;

final class CreditNoteData
{
    /** @param list<array{invoice_item_id:int, quantity:string, restock?:string}> $items */
    public function __construct(
        public readonly int $invoiceId,
        public readonly array $items,
        public readonly ?string $reason = null,
        public readonly string $date = '',
        public readonly ?string $idempotencyToken = null,
    ) {}
}
