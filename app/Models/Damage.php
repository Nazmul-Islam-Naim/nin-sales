<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Damage extends Model
{
    protected $fillable = ['damage_date', 'product_id', 'stock_lot_id', 'quantity', 'unit_cost', 'reason', 'note', 'credit_note_id', 'voided_at', 'created_by'];

    protected function casts(): array
    {
        return ['damage_date' => 'date:Y-m-d', 'quantity' => 'decimal:3', 'unit_cost' => 'decimal:4', 'voided_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(StockLot::class, 'stock_lot_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
