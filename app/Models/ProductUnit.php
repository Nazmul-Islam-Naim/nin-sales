<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductUnit extends Model
{
    protected $fillable = ['unit_name', 'qty_in_base', 'is_base', 'mrp', 'wholesale_price', 'barcode'];

    protected function casts(): array
    {
        return ['qty_in_base' => 'decimal:3', 'is_base' => 'boolean', 'mrp' => 'decimal:2', 'wholesale_price' => 'decimal:2'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
