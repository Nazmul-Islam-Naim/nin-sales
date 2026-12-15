<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockCount extends Model
{
    protected $fillable = ['count_date', 'product_id', 'system_qty', 'counted_qty', 'difference', 'reason', 'adjusted', 'created_by'];

    protected function casts(): array
    {
        return ['count_date' => 'date:Y-m-d', 'system_qty' => 'decimal:3', 'counted_qty' => 'decimal:3', 'difference' => 'decimal:3', 'adjusted' => 'boolean'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
