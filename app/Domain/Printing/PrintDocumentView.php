<?php

namespace App\Domain\Printing;

/**
 * The only thing print templates read. By construction it holds no cost, profit, cost_at_sale, lot cost, internal flag or bank number.
 *
 * @phpstan-type Line array{name:string, qty:string, mrp:?string, price:string, total:string}
 */
final readonly class PrintDocumentView
{
    /**
     * @param  'invoice'|'receipt'|'credit_note'|'debit_note'|'quotation'|'test'  $kind
     * @param  array{name:string, address:string, phone:string, logo_url:?string}  $company
     * @param  array{name:string, phone:string}  $party
     * @param  list<array{name:string, qty:string, mrp:?string, price:string, total:string}>  $lines
     * @param  list<array{key:string, amount:string}>  $totals
     * @param  array{layout:string, seller_bin:string, party_bin:string, included:bool}|null  $vat  null = no VAT or BIN line; then lines also carry vat_rate and vat
     */
    public function __construct(
        public string $kind,
        public string $number,
        public string $date,
        public array $company,
        public array $party,
        public array $lines,
        public array $totals,
        public ?string $account,
        public ?string $note,
        public ?string $footer,
        public int $copy_no,
        public bool $is_reprint,
        public ?array $vat = null,
        public ?string $valid_until = null, // quotation only (spec 030)
    ) {}
}
