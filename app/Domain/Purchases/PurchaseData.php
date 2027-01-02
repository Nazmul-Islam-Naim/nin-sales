<?php

namespace App\Domain\Purchases;

/** item = [product_unit_id:int, quantity:string, unit_cost:string, expiry_date:?string, vat_amount?:string]; without vat_amount the service uses the suggested VAT */
final readonly class PurchaseData
{
    public function __construct(
        public int $supplierId,
        public string $date,
        public ?string $supplierInvoiceNo,
        public ?string $note,
        public array $items,
        public string $paidAmount = '0',
        public ?int $accountId = null,
        public ?string $token = null,
    ) {}
}
