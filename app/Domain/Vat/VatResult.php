<?php

namespace App\Domain\Vat;

/** VAT of one document: one entry per input line, same keys. */
final readonly class VatResult
{
    /** @param array<int|string, array{vat_category_name:?string, vat_rate:string, vat_amount:string}> $lines */
    public function __construct(
        public array $lines,
        public string $vatTotal,
    ) {}
}
