<?php

namespace App\Models;

use App\Models\Concerns\InsertOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Insert-only history. Written only by App\Domain\Stock\StockWriter. */
class StockMovement extends Model
{
    use InsertOnly;

    public const UPDATED_AT = null;

    protected $fillable = ['product_id', 'stock_lot_id', 'type', 'quantity', 'ref_type', 'ref_id', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3'];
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
