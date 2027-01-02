<?php

namespace App\Domain\Stock;

use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockLot;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Numeric;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class StockCountService
{
    public function __construct(private AuditService $audit, private StockWriter $stock) {}

    /** A session is just a count date; rows are grouped by it. */
    public function startSession(string $date): string
    {
        $this->date($date);

        return $date;
    }

    public function addRow(int $productId, string $countedQty, ?string $reason, string $date, User $by): StockCount
    {
        Gate::forUser($by)->authorize('stock.adjust');
        $this->date($date);
        $err = [];
        $product = Product::find($productId);
        if (! $product || ! $product->is_active) {
            $err['product_id'] = __('validation.exists', ['attribute' => 'product_id']);
        }
        $counted = trim($countedQty);
        if (! preg_match('/^\d{1,11}(\.\d{1,3})?$/', $counted)) {
            $err['counted_qty'] = __('validation.numeric', ['attribute' => 'counted_qty']);
        }
        $reason = $reason === null || trim($reason) === '' ? null : trim($reason);
        if (mb_strlen((string) $reason) > 255) {
            $err['reason'] = __('validation.max.string', ['attribute' => 'reason', 'max' => Numeric::format(255)]);
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return DB::transaction(function () use ($product, $counted, $reason, $date, $by) {
            $system = $this->stock->currentStock($product);
            $counted = bcadd($counted, '0', 3);

            return StockCount::create([
                'count_date' => $date, 'product_id' => $product->id, 'system_qty' => $system, 'counted_qty' => $counted,
                'difference' => bcsub($counted, $system, 3), 'reason' => $reason, 'adjusted' => false, 'created_by' => $by->id,
            ]);
        });
    }

    public function adjust(StockCount $row, User $by): StockCount
    {
        Gate::forUser($by)->authorize('stock.adjust');

        return DB::transaction(function () use ($row) {
            $fresh = StockCount::lockForUpdate()->findOrFail($row->id);
            if ($fresh->adjusted) {
                throw new StockRuleException('stock.errors.already_adjusted');
            }
            $product = Product::withTrashed()->findOrFail($fresh->product_id);
            $diff = bcadd((string) $fresh->difference, '0', 3);
            $before = $this->stock->currentStock($product);

            if (bccomp($diff, '0', 3) > 0) {
                // earliest-expiry open lot, else the no-expiry lot
                $lot = StockLot::where('product_id', $product->id)->where('quantity', '>', 0)->whereNotNull('expiry_date')->orderBy('expiry_date')->orderBy('id')->first();
                $this->stock->receive($product, $diff, $lot?->expiry_date?->toDateString(), 'adjustment', $fresh, null, $fresh->reason, $lot?->purchase_item_id);
            } elseif (bccomp($diff, '0', 3) < 0) {
                $this->stock->issue($product, ltrim($diff, '-'), 'adjustment', $fresh, $fresh->reason);
            }

            $fresh->update(['adjusted' => true]);
            $this->audit->record(AuditAction::STOCK_ADJUSTED, $fresh, ['quantity' => $before], ['quantity' => $this->stock->currentStock($product)], $fresh->reason);
            $row->setRawAttributes($fresh->getAttributes(), true);

            return $row;
        });
    }

    /** @return int how many rows were adjusted (rows with a difference that are still open) */
    public function adjustAll(string $date, User $by): int
    {
        Gate::forUser($by)->authorize('stock.adjust');
        $this->date($date);

        return DB::transaction(function () use ($date, $by) {
            $rows = StockCount::whereDate('count_date', $date)->where('adjusted', false)->where('difference', '<>', 0)->orderBy('id')->get();
            foreach ($rows as $r) {
                $this->adjust($r, $by);
            }

            return $rows->count();
        });
    }

    /** @return Collection<int, StockCount> */
    public function rows(string $date): Collection
    {
        return StockCount::with('product')->whereDate('count_date', $date)->orderBy('id')->get();
    }

    private function date(string $d): void
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || ! checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4))) {
            throw ValidationException::withMessages(['date' => __('validation.date', ['attribute' => 'date'])]);
        }
    }
}
