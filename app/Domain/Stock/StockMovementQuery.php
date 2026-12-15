<?php

namespace App\Domain\Stock;

use App\Models\StockMovement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** Read-only history. filters: product_id, type, ref_type, from, to (dates, inclusive). */
class StockMovementQuery
{
    public function search(array $filters, int $perPage = 50): LengthAwarePaginator
    {
        return StockMovement::with(['product', 'creator:id,name'])
            ->when(! empty($filters['product_id']), fn ($w) => $w->where('product_id', $filters['product_id']))
            ->when(! empty($filters['type']), fn ($w) => $w->where('type', $filters['type']))
            ->when(! empty($filters['ref_type']), fn ($w) => $w->where('ref_type', $filters['ref_type']))
            ->when(! empty($filters['from']), fn ($w) => $w->whereDate('created_at', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($w) => $w->whereDate('created_at', '<=', $filters['to']))
            ->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);
    }
}
