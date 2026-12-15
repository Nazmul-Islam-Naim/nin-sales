<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseItem extends Model
{
    protected $fillable = ['purchase_id', 'product_unit_id', 'quantity', 'base_qty', 'unit_cost', 'base_unit_cost', 'vat_amount', 'line_total', 'expiry_date'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3', 'base_qty' => 'decimal:3', 'unit_cost' => 'decimal:4', 'base_unit_cost' => 'decimal:4',
            'vat_amount' => 'decimal:2', 'line_total' => 'decimal:2', 'expiry_date' => 'date',
        ];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'product_unit_id');
    }
}
