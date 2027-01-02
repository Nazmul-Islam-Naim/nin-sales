<?php

namespace App\Models;

use App\Models\Concerns\InsertOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Insert-only. */
class SupplierReturnItem extends Model
{
    use InsertOnly;

    protected $fillable = ['supplier_return_id', 'purchase_item_id', 'quantity', 'base_qty', 'unit_cost', 'vat_amount', 'line_total'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'base_qty' => 'decimal:3', 'unit_cost' => 'decimal:4', 'vat_amount' => 'decimal:2', 'line_total' => 'decimal:2'];
    }

    public function supplierReturn(): BelongsTo
    {
        return $this->belongsTo(SupplierReturn::class);
    }

    public function purchaseItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseItem::class);
    }
}
