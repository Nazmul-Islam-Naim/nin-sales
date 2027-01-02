<?php

namespace App\Domain\Invoices;

/**
 * rows (per input row, same index): line_total, base_qty, available, short, price_changed.
 * creditRule (spec 031): none | confirm | approval | approved | block.
 * belowCost is null unless the caller can see cost (never a hint for others); shortProducts = list of [name, available].
 */
final readonly class InvoicePreview
{
    public function __construct(
        public string $subtotal,
        public string $discountTotal,
        public string $vatTotal,
        public string $total,
        public string $paid,
        public string $dueBefore,
        public string $creditLimit,
        public string $dueAfter,
        public bool $overLimit,
        public array $rows,
        public array $shortProducts,
        public ?array $belowCost,
        public bool $vatIncluded = false,
        public string $creditRule = 'none',
    ) {}

    /** What this sale adds to the due. */
    public function creditAmount(): string
    {
        return bcsub($this->total, $this->paid, 2);
    }
}
