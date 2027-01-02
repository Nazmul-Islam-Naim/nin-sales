<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Written only by PurchaseService: recorded, then at most voided. Never edited or deleted. */
class Purchase extends Model
{
    protected $fillable = [
        'purchase_no', 'supplier_id', 'purchase_date', 'supplier_invoice_no', 'subtotal', 'vat_total', 'total', 'paid_amount', 'vat_mode_snapshot',
        'status', 'void_reason', 'voided_by', 'voided_at', 'note', 'idempotency_token', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date', 'voided_at' => 'datetime',
            'subtotal' => 'decimal:2', 'vat_total' => 'decimal:2', 'total' => 'decimal:2', 'paid_amount' => 'decimal:2',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class)->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class)->orderBy('id');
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
