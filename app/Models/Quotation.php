<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// spec: 030-inbox-and-quotation
/** Written only by QuotationService: created, then ordered or cancelled. Prices and lines are never edited. */
class Quotation extends Model
{
    protected $fillable = [
        'quotation_no', 'website_request_id', 'retailer_id', 'quotation_date', 'valid_until', 'subtotal', 'discount_type', 'discount_value',
        'discount_total', 'vat_total', 'prices_include_vat', 'total', 'note', 'status', 'invoice_id', 'idempotency_token', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'quotation_date' => 'date', 'valid_until' => 'date', 'prices_include_vat' => 'boolean', 'subtotal' => 'decimal:2',
            'discount_value' => 'decimal:2', 'discount_total' => 'decimal:2', 'vat_total' => 'decimal:2', 'total' => 'decimal:2',
        ];
    }

    /** open | expired | ordered | cancelled */
    public function state(): string
    {
        return $this->status === 'open' && $this->valid_until->lt(today()) ? 'expired' : $this->status;
    }

    /** Once, unless the invoice it became was voided. */
    public function canBeOrdered(): bool
    {
        return $this->status === 'open' || ($this->status === 'ordered' && $this->invoice?->status === 'void');
    }

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class)->orderBy('id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(WebsiteRequest::class, 'website_request_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
