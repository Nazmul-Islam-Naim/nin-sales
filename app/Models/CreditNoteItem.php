<?php

namespace App\Models;

use App\Models\Concerns\InsertOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Insert-only. */
class CreditNoteItem extends Model
{
    use InsertOnly;

    protected $fillable = ['credit_note_id', 'invoice_item_id', 'quantity', 'base_qty', 'unit_price', 'vat_amount', 'line_total', 'restock'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'base_qty' => 'decimal:3', 'unit_price' => 'decimal:2', 'vat_amount' => 'decimal:2', 'line_total' => 'decimal:2'];
    }

    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(CreditNote::class);
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }
}
