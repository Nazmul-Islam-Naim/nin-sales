<?php

namespace App\Domain\Stock;

use App\Domain\Purchases\StockMovementWriter;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseItem;
use App\Models\StockLot;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

/** The only writer of stock_lots and stock_movements. Every method must run inside the caller's transaction. */
class StockWriter implements StockMovementWriter
{
    /** @param PurchaseItem $source */
    public function increase(ProductUnit $unit, string $baseQty, ?string $expiryDate, Model $source): void
    {
        $product = Product::withTrashed()->findOrFail($unit->product_id);
        $this->receive($product, $baseQty, $expiryDate, 'purchase', $source, bcadd((string) $source->base_unit_cost, '0', 4), null, (int) $source->getKey());
    }

    /** @param PurchaseItem $source */
    public function decrease(ProductUnit $unit, string $baseQty, Model $source): void
    {
        $product = Product::withTrashed()->findOrFail($unit->product_id);
        $this->draw($product, $baseQty, 'purchase_void', $source, null, false, null, (int) $source->getKey());
    }

    public function currentStock(Product $product): string
    {
        return number_format((float) StockLot::where('product_id', $product->id)->sum('quantity'), 3, '.', '');
    }

    public function receive(Product $p, string $baseQty, ?string $expiry, string $type, ?Model $refDoc, ?string $unitCost, ?string $note = null, ?int $purchaseItemId = null): StockLot
    {
        $this->assertTransaction();
        $qty = $this->positive($baseQty);
        $lot = $this->findLot($p->id, $expiry, $purchaseItemId);
        if (! $lot) {
            $cost = $unitCost ?? (string) DB::table('products')->where('id', $p->id)->value('avg_cost');
            $lot = StockLot::create(['product_id' => $p->id, 'expiry_date' => $expiry, 'quantity' => '0.000', 'unit_cost' => bcadd($cost, '0', 4), 'purchase_item_id' => $purchaseItemId]);
        } elseif ($unitCost !== null) {
            $lot->unit_cost = bcadd($unitCost, '0', 4);
        }
        $this->apply($lot, $qty, $type, $refDoc, $note);

        return $lot;
    }

    /** @return list<array{0: StockLot, 1: string}> lots touched with the quantity taken from each */
    public function issue(Product $p, string $baseQty, string $type, ?Model $refDoc, ?string $note = null, bool $allowNegative = false, ?StockLot $lot = null, bool $excludeExpired = false): array
    {
        return $this->draw($p, $baseQty, $type, $refDoc, $note, $allowNegative, $lot, null, $excludeExpired);
    }

    /** Sellable now: lots with stock that are not expired (the expiry day itself still counts). Read-only. */
    public function availableForSale(Product $p): string
    {
        $q = StockLot::where('product_id', $p->id)->where('quantity', '>', 0);

        return number_format((float) $this->notExpired($q)->sum('quantity'), 3, '.', '');
    }

    /** Puts stock back into the very lot it came from (sale void) and writes one positive movement. */
    public function restore(StockLot $lot, string $baseQty, string $type, ?Model $refDoc, ?string $note = null): void
    {
        $this->assertTransaction();
        $qty = $this->positive($baseQty);
        $this->apply(StockLot::lockForUpdate()->findOrFail($lot->id), $qty, $type, $refDoc, $note);
    }

    private function notExpired($query)
    {
        return $query->where(fn ($w) => $w->whereNull('expiry_date')->orWhereDate('expiry_date', '>=', now()->toDateString()));
    }

    /** @return Collection<int, StockLot> FEFO order, empty lots left out */
    public function lotsFor(Product $p): Collection
    {
        return $this->fefo(StockLot::where('product_id', $p->id)->where('quantity', '<>', 0))->get();
    }

    /** FEFO: earliest expiry first, no expiry last, oldest lot first. */
    private function fefo($query)
    {
        return $query->orderByRaw('expiry_date is null')->orderBy('expiry_date')->orderBy('id');
    }

    private function draw(Product $p, string $baseQty, string $type, ?Model $refDoc, ?string $note, bool $allowNegative, ?StockLot $only, ?int $preferItemId = null, bool $excludeExpired = false): array
    {
        $this->assertTransaction();
        $qty = $this->positive($baseQty);

        $query = StockLot::where('product_id', $p->id)->lockForUpdate(); // lock before reading so a parallel sale waits and then sees the new quantity
        if ($only) {
            $lots = $query->where('id', $only->id)->get();
            if ($lots->isEmpty()) {
                throw ValidationException::withMessages(['lot_id' => __('validation.exists', ['attribute' => 'lot_id'])]);
            }
        } else {
            $query->where('quantity', '>', 0);
            $excludeExpired && $this->notExpired($query);
            $lots = $this->fefo($query)->get();
            if ($preferItemId) {
                $lots = $lots->sortBy(fn (StockLot $l) => $l->purchase_item_id === $preferItemId ? 0 : 1)->values();
            }
        }

        $available = $lots->reduce(fn ($c, $l) => bccomp((string) $l->quantity, '0', 3) > 0 ? bcadd($c, (string) $l->quantity, 3) : $c, '0.000');
        if (bccomp($available, $qty, 3) < 0 && ! $allowNegative) {
            throw new InsufficientStock($p, bcsub($qty, $available, 3));
        }

        $touched = [];
        $left = $qty;
        foreach ($lots as $lot) {
            if (bccomp($left, '0', 3) <= 0) {
                break;
            }
            if (bccomp((string) $lot->quantity, '0', 3) <= 0) {
                continue;
            }
            $take = bccomp((string) $lot->quantity, $left, 3) < 0 ? (string) $lot->quantity : $left;
            $this->apply($lot, '-'.$take, $type, $refDoc, $note);
            $touched[] = [$lot, bcadd($take, '0', 3)];
            $left = bcsub($left, $take, 3);
        }
        if (bccomp($left, '0', 3) > 0) { // only reachable with $allowNegative
            $target = $only ?? ($touched ? end($touched)[0] : $this->findLot($p->id, null, null) ?? StockLot::create([
                'product_id' => $p->id, 'expiry_date' => null, 'quantity' => '0.000', 'unit_cost' => bcadd((string) DB::table('products')->where('id', $p->id)->value('avg_cost'), '0', 4), 'purchase_item_id' => null,
            ]));
            $this->apply($target, '-'.$left, $type, $refDoc, trim($note.' allowed negative'));
            $touched[] = [$target, $left];
        }

        return $touched;
    }

    private function findLot(int $productId, ?string $expiry, ?int $purchaseItemId): ?StockLot
    {
        $q = StockLot::where('product_id', $productId)->lockForUpdate();
        $expiry === null ? $q->whereNull('expiry_date') : $q->whereDate('expiry_date', $expiry);
        $purchaseItemId === null ? $q->whereNull('purchase_item_id') : $q->where('purchase_item_id', $purchaseItemId);

        return $q->first();
    }

    /** Moves the lot by a signed quantity and writes the matching movement. */
    private function apply(StockLot $lot, string $delta, string $type, ?Model $refDoc, ?string $note): void
    {
        $by = Auth::id() ?? throw new LogicException('Stock changes need an authenticated user.');
        $lot->quantity = bcadd((string) $lot->quantity, $delta, 3);
        $lot->save();
        [$refType, $refId] = $this->ref($refDoc);
        StockMovement::create([
            'product_id' => $lot->product_id, 'stock_lot_id' => $lot->id, 'type' => $type, 'quantity' => $delta,
            'ref_type' => $refType, 'ref_id' => $refId, 'note' => $note === null || $note === '' ? null : mb_substr($note, 0, 255), 'created_by' => $by,
        ]);
    }

    /** @return array{0: ?string, 1: ?int} */
    private function ref(?Model $m): array
    {
        if (! $m) {
            return [null, null];
        }
        if ($m instanceof PurchaseItem) {
            return ['purchase', (int) $m->purchase_id];
        }

        return [Relation::getMorphAlias($m::class), (int) $m->getKey()];
    }

    private function positive(string $qty): string
    {
        $qty = bcadd($qty, '0', 3);
        if (bccomp($qty, '0', 3) <= 0) {
            throw new InvalidArgumentException('Stock quantity must be positive.');
        }

        return $qty;
    }

    private function assertTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('StockWriter must be called inside a DB transaction.');
        }
    }
}
