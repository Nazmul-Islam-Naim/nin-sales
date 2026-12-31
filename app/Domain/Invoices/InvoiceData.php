<?php

namespace App\Domain\Invoices;

/** item = [product_unit_id:int, quantity:string, unit_price:string, discount_amount:string='0'] */
final readonly class InvoiceData
{
    public function __construct(
        public int $retailerId,
        public string $date,
        public array $items,
        public ?string $discountType = null,
        public string $discountValue = '0',
        public string $paidAmount = '0',
        public ?int $accountId = null,
        public ?string $note = null,
        public ?string $token = null,
        public bool $confirmedOverLimit = false,
        public string $source = 'order',
    ) {}
}
