<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Written only by App\Domain\Stock\StockWriter. Never deleted; a lot at zero stays for history. */
class StockLot extends Model
{
    protected $fillable = ['product_id', 'expiry_date', 'quantity', 'unit_cost', 'purchase_item_id'];

    protected function casts(): array
    {
        return ['expiry_date' => 'date:Y-m-d', 'quantity' => 'decimal:3', 'unit_cost' => 'decimal:4'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function delete()
    {
        throw new \LogicException('stock_lots are never deleted');
    }
}
