<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Written only by InvoiceService: created, then at most voided. Never edited or deleted (no such method exists). */
class Invoice extends Model
{
    /** The approval this sale was saved with (spec 031). */
    public function creditApproval(): HasOne
    {
        return $this->hasOne(CreditApproval::class);
    }

    protected $fillable = [
        'invoice_no', 'fiscal_year', 'serial', 'retailer_id', 'invoice_date', 'source', 'subtotal', 'discount_type', 'discount_value',
        'discount_total', 'vat_total', 'total', 'paid_amount', 'due_before', 'credit_limit_snapshot', 'over_limit', 'vat_mode_snapshot',
        'prices_include_vat', 'status', 'void_reason', 'voided_by', 'voided_at', 'print_count', 'note', 'idempotency_token', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'datetime', 'voided_at' => 'datetime', 'over_limit' => 'boolean', 'prices_include_vat' => 'boolean',
            'subtotal' => 'decimal:2', 'discount_value' => 'decimal:2', 'discount_total' => 'decimal:2', 'vat_total' => 'decimal:2',
            'total' => 'decimal:2', 'paid_amount' => 'decimal:2', 'due_before' => 'decimal:2', 'credit_limit_snapshot' => 'decimal:2',
        ];
    }

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
