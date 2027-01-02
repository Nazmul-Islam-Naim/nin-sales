<?php

namespace App\Domain\Stock;

use App\Domain\Settings\SettingService;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\User;
use App\Support\Numeric;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder as QB;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Read side of stock: lists, warnings and value. Never writes. */
class StockQuery
{
    public function __construct(private SettingService $settings) {}

    /** One grouped query for any number of products.
     * @param  list<int>  $productIds
     * @return array<int, array{qty: string, lots: int, nearest_expiry: ?string}> */
    public function totals(array $productIds): array
    {
        $out = [];
        foreach ($productIds as $id) {
            $out[(int) $id] = ['qty' => '0.000', 'lots' => 0, 'nearest_expiry' => null];
        }
        if (! $productIds) {
            return $out;
        }
        foreach ($this->sums()->whereIn('product_id', $productIds)->get() as $r) {
            $out[(int) $r->product_id] = ['qty' => $this->fmt($r->q), 'lots' => (int) $r->lots, 'nearest_expiry' => $r->ne ? substr((string) $r->ne, 0, 10) : null];
        }

        return $out;
    }

    /** @return 'ok'|'low'|'out' */
    public function status(Product $p, string $qty): string
    {
        if (bccomp($qty, '0', 3) <= 0) {
            return 'out';
        }
        $min = (string) $p->min_stock;

        return bccomp($min, '0', 3) > 0 && bccomp($qty, $min, 3) <= 0 ? 'low' : 'ok';
    }

    /** @return Collection<int, Product> active products with stock_qty, 0 < qty <= min_stock or out of stock with a min_stock */
    public function lowStock(): Collection
    {
        return $this->productsWithQty()->where('products.min_stock', '>', 0)->whereRaw('coalesce(s.q, 0) <= products.min_stock')
            ->orderBy('products.name_en')->get()->each(fn ($p) => $p->stock_qty = $this->fmt($p->stock_qty));
    }

    /** @return Collection<int, StockLot> lots with stock that expire from today within $days */
    public function expiringSoon(?int $days = null): Collection
    {
        $days ??= $this->settings->int('expiry_warning_days');

        return StockLot::with('product')->where('quantity', '>', 0)->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '>=', Carbon::today()->toDateString())->whereDate('expiry_date', '<=', Carbon::today()->addDays($days)->toDateString())
            ->orderBy('expiry_date')->orderBy('id')->get();
    }

    /** @return Collection<int, StockLot> */
    public function expired(): Collection
    {
        return StockLot::with('product')->where('quantity', '>', 0)->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<', Carbon::today()->toDateString())->orderBy('expiry_date')->orderBy('id')->get();
    }

    /** Quantity x lot cost; null unless the user may see costs. */
    public function stockValue(User $by): ?string
    {
        if (! Gate::forUser($by)->allows('product.view_cost')) {
            return null;
        }

        return number_format((float) StockLot::where('quantity', '>', 0)->sum(DB::raw('quantity * unit_cost')), 2, '.', '');
    }

    /** Greedy from the largest unit: 53 pieces with a 12-pack => [{Carton,4},{Piece,5}].
     * @return list<array{unit_name: string, qty: string}> */
    public function breakdown(Product $p, string $baseQty): array
    {
        $units = $p->relationLoaded('units') ? $p->units->sortByDesc(fn ($u) => (float) $u->qty_in_base)->values() : $p->units()->reorder()->orderByDesc('qty_in_base')->get();
        if ($units->isEmpty() || bccomp($baseQty, '0', 3) == 0) {
            return [];
        }
        if (bccomp($baseQty, '0', 3) < 0) {
            return [['unit_name' => (string) ($units->firstWhere('is_base', true) ?? $units->last())->unit_name, 'qty' => $this->trim($baseQty)]];
        }
        $rest = bcadd($baseQty, '0', 3);
        $out = [];
        foreach ($units as $i => $u) {
            $size = (string) $u->qty_in_base;
            $n = $i === $units->count() - 1 ? $rest : bcdiv($rest, $size, 0);
            if (bccomp($n, '0', 3) > 0) {
                $out[] = ['unit_name' => (string) $u->unit_name, 'qty' => $this->trim($n)];
                $rest = bcsub($rest, bcmul($n, $size, 3), 3);
            }
        }

        return $out;
    }

    /** "4 Carton 5 Piece" in the current language's digits; "0" when there is nothing. */
    public function breakdownText(Product $p, string $baseQty): string
    {
        return implode(' ', array_map(fn (array $b) => Numeric::format($b['qty']).' '.$b['unit_name'], $this->breakdown($p, $baseQty))) ?: Numeric::format('0');
    }

    /** filters: q (name/SKU/barcode), category_id, status (low|out|expiring|expired). Active products only. */
    public function search(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        $q = trim((string) ($filters['q'] ?? ''));
        $today = Carbon::today()->toDateString();
        $lotExists = fn (QB $w) => $w->from('stock_lots')->selectRaw('1')->whereColumn('stock_lots.product_id', 'products.id')->where('stock_lots.quantity', '>', 0)->whereNotNull('stock_lots.expiry_date');

        return $this->productsWithQty()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('products.name_en', 'like', "%$q%")->orWhere('products.name_bn', 'like', "%$q%")->orWhere('products.sku', 'like', "%$q%")
                ->orWhereExists(fn ($e) => $e->from('product_units')->selectRaw('1')->whereColumn('product_units.product_id', 'products.id')->where('product_units.barcode', 'like', "%$q%"))))
            ->when(! empty($filters['category_id']), fn ($w) => $w->where('products.category_id', $filters['category_id']))
            ->when(($filters['status'] ?? '') === 'out', fn ($w) => $w->whereRaw('coalesce(s.q, 0) <= 0'))
            ->when(($filters['status'] ?? '') === 'low', fn ($w) => $w->where('products.min_stock', '>', 0)->whereRaw('coalesce(s.q, 0) > 0 and coalesce(s.q, 0) <= products.min_stock'))
            ->when(($filters['status'] ?? '') === 'expiring', fn ($w) => $w->whereExists(fn ($e) => $lotExists($e)->whereDate('stock_lots.expiry_date', '>=', $today)
                ->whereDate('stock_lots.expiry_date', '<=', Carbon::today()->addDays($this->settings->int('expiry_warning_days'))->toDateString())))
            ->when(($filters['status'] ?? '') === 'expired', fn ($w) => $w->whereExists(fn ($e) => $lotExists($e)->whereDate('stock_lots.expiry_date', '<', $today)))
            ->orderBy('products.name_en')->orderBy('products.id')
            ->paginate($perPage)
            ->through(function ($p) {
                $p->stock_qty = $this->fmt($p->stock_qty);
                $p->lot_count = (int) $p->lot_count;

                return $p;
            });
    }

    /**
     * Stock of every active product, and of any other product that still has some, so the value adds up to stockValue().
     *
     * @return Collection<int, Product> with units, stock_qty and, only for a cost viewer, stock_value
     */
    public function report(User $by, ?int $categoryId = null): Collection
    {
        $seesCost = Gate::forUser($by)->allows('product.view_cost');
        $sums = DB::table('stock_lots')->selectRaw('product_id, sum(quantity) as q'.($seesCost ? ', sum(case when quantity > 0 then quantity * unit_cost else 0 end) as v' : ''))->groupBy('product_id');

        return Product::withTrashed()->selectFor($by)->addSelect(DB::raw('coalesce(s.q, 0) as stock_qty'))->when($seesCost, fn ($q) => $q->addSelect(DB::raw('coalesce(s.v, 0) as stock_value')))
            ->leftJoinSub($sums, 's', 's.product_id', '=', 'products.id')->with('units')
            ->where(fn ($w) => $w->where(fn ($x) => $x->where('products.is_active', true)->whereNull('products.deleted_at'))->orWhereRaw('coalesce(s.q, 0) <> 0'))
            ->when($categoryId, fn ($q) => $q->where('products.category_id', $categoryId))
            ->orderBy('products.name_en')->orderBy('products.id')->get()
            ->each(function (Product $p) use ($seesCost) {
                $p->stock_qty = $this->fmt($p->stock_qty);
                if ($seesCost) {
                    $p->stock_value = number_format((float) $p->stock_value, 2, '.', '');
                }
            });
    }

    private function productsWithQty()
    {
        return Product::query()->leftJoinSub($this->sums(), 's', 's.product_id', '=', 'products.id')->where('products.is_active', true)
            ->select('products.*', DB::raw('coalesce(s.q, 0) as stock_qty'), 's.ne as nearest_expiry', DB::raw('coalesce(s.lots, 0) as lot_count'));
    }

    private function sums(): QB
    {
        return DB::table('stock_lots')->selectRaw('product_id, sum(quantity) as q, sum(case when quantity <> 0 then 1 else 0 end) as lots, min(case when quantity > 0 then expiry_date end) as ne')->groupBy('product_id');
    }

    private function fmt(mixed $n): string
    {
        return number_format((float) $n, 3, '.', '');
    }

    private function trim(string $n): string
    {
        return str_contains($n, '.') ? rtrim(rtrim($n, '0'), '.') : $n;
    }
}
