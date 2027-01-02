<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// spec: 030-inbox-and-quotation
class QuotationItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['product_unit_id', 'quantity', 'list_price', 'unit_price', 'mrp', 'discount_amount', 'vat_rate', 'vat_amount', 'line_total'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3', 'list_price' => 'decimal:2', 'unit_price' => 'decimal:2', 'mrp' => 'decimal:2',
            'discount_amount' => 'decimal:2', 'vat_rate' => 'decimal:2', 'vat_amount' => 'decimal:2', 'line_total' => 'decimal:2',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'product_unit_id');
    }
}
