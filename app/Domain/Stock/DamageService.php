<?php

namespace App\Domain\Stock;

use App\Models\Damage;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Numeric;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DamageService
{
    public function __construct(private AuditService $audit, private StockWriter $stock) {}

    public function create(int $productId, ?int $lotId, string $qty, string $reason, ?string $note, string $date, User $by): Damage
    {
        Gate::forUser($by)->authorize('damage.create');
        $err = [];
        $product = Product::find($productId);
        if (! $product) {
            $err['product_id'] = __('validation.exists', ['attribute' => 'product_id']);
        }
        $qty = trim($qty);
        if (! preg_match('/^\d{1,11}(\.\d{1,3})?$/', $qty) || bccomp($qty, '0', 3) <= 0) {
            $err['quantity'] = __('validation.gt.numeric', ['attribute' => 'quantity', 'value' => 0]);
        }
        if (! in_array($reason, ['broken', 'expired', 'lost', 'other'], true)) {
            $err['reason'] = __('validation.in', ['attribute' => 'reason']);
        }
        $note = $note === null || trim($note) === '' ? null : trim($note);
        if (mb_strlen((string) $note) > 255) {
            $err['note'] = __('validation.max.string', ['attribute' => 'note', 'max' => Numeric::format(255)]);
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
            $err['date'] = __('validation.date', ['attribute' => 'date']);
        }
        $lot = null;
        if ($product && $lotId) {
            $lot = StockLot::where('product_id', $product->id)->find($lotId);
            if (! $lot) {
                $err['lot_id'] = __('validation.exists', ['attribute' => 'lot_id']);
            }
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return DB::transaction(function () use ($product, $lot, $qty, $reason, $note, $date, $by) {
            $d = Damage::create([
                'damage_date' => $date, 'product_id' => $product->id, 'stock_lot_id' => $lot?->id, 'quantity' => bcadd($qty, '0', 3),
                'unit_cost' => '0.0000', 'reason' => $reason, 'note' => $note, 'created_by' => $by->id,
            ]);
            $touched = $this->stock->issue($product, $qty, 'damage', $d, $note, false, $lot); // InsufficientStock rolls everything back

            $value = '0';
            foreach ($touched as [$l, $q]) {
                $value = bcadd($value, bcmul((string) $l->unit_cost, $q, 7), 7);
            }
            $d->update([
                'unit_cost' => bcdiv($value, bcadd($qty, '0', 3), 4), // weighted when FEFO spans lots
                'stock_lot_id' => $lot?->id ?? (count($touched) === 1 ? $touched[0][0]->id : null),
            ]);
            $this->audit->record(AuditAction::STOCK_ADJUSTED, $d, [], ['damage' => ['product_id' => $product->id, 'quantity' => $d->quantity, 'reason' => $reason]], $note);

            return $d;
        });
    }

    /** filters: product_id, reason, from, to. */
    public function search(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return Damage::with(['product', 'lot', 'creator:id,name'])
            ->when(! empty($filters['product_id']), fn ($w) => $w->where('product_id', $filters['product_id']))
            ->when(! empty($filters['reason']), fn ($w) => $w->where('reason', $filters['reason']))
            ->when(! empty($filters['from']), fn ($w) => $w->whereDate('damage_date', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($w) => $w->whereDate('damage_date', '<=', $filters['to']))
            ->orderByDesc('damage_date')->orderByDesc('id')->paginate($perPage);
    }
}
