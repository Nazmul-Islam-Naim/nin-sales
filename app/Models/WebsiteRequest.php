<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// spec: 029-public-catalog-website
class WebsiteRequest extends Model
{
    public const TYPES = ['order', 'quotation'];

    public const STATUSES = ['new', 'contacted', 'done', 'cancelled'];

    protected $fillable = [
        'reference', 'type', 'name', 'phone', 'shop_name', 'address', 'note', 'submit_token', 'ip',
        'retailer_id', 'status', 'invoice_id', 'staff_note', 'handled_by', 'handled_at', // spec 030
    ];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    /** Has an invoice that still counts. */
    public function isOrdered(): bool
    {
        return $this->invoice !== null && $this->invoice->status !== 'void';
    }

    /** An order or quotation may be made from it. */
    public function canBeUsed(): bool
    {
        return in_array($this->status, ['new', 'contacted'], true) || ($this->status === 'done' && $this->invoice?->status === 'void');
    }

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class)->withTrashed();
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class)->orderBy('id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(WebsiteRequestItem::class);
    }
}
