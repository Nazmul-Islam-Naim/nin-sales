<?php

namespace App\Models;

use App\Models\Concerns\InsertOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Insert-only. cost_at_sale is hidden from serialization; InvoiceService also leaves it out of the query for users without product.view_cost. */
class InvoiceItem extends Model
{
    use InsertOnly;

    /** Every column except cost_at_sale. */
    public const PUBLIC_COLUMNS = [
        'id', 'invoice_id', 'product_unit_id', 'stock_lot_id', 'quantity', 'base_qty', 'list_price', 'price_source', 'unit_price', 'mrp',
        'discount_amount', 'vat_category_name', 'vat_rate', 'vat_amount', 'line_total', 'created_at', 'updated_at',
    ];

    protected $fillable = [
        'invoice_id', 'product_unit_id', 'stock_lot_id', 'quantity', 'base_qty', 'list_price', 'price_source', 'unit_price', 'mrp',
        'discount_amount', 'vat_category_name', 'vat_rate', 'vat_amount', 'cost_at_sale', 'line_total',
    ];

    protected $hidden = ['cost_at_sale'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3', 'base_qty' => 'decimal:3', 'list_price' => 'decimal:2', 'unit_price' => 'decimal:2', 'mrp' => 'decimal:2',
            'discount_amount' => 'decimal:2', 'vat_rate' => 'decimal:2', 'vat_amount' => 'decimal:2', 'cost_at_sale' => 'decimal:4', 'line_total' => 'decimal:2',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class, 'product_unit_id');
    }

    public function lot(): BelongsTo
    {
        return $this->belongsTo(StockLot::class, 'stock_lot_id');
    }
}
