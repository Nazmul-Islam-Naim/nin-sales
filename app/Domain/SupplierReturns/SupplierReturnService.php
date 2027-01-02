<?php

namespace App\Domain\SupplierReturns;

use App\Domain\Invoices\NumberAllocator;
use App\Domain\Products\UnitConverter;
use App\Domain\Purchases\AverageCost;
use App\Domain\Purchases\PurchaseService;
use App\Domain\Stock\StockWriter;
use App\Domain\Suppliers\SupplierBalance;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockLot;
use App\Models\SupplierReturn;
use App\Models\SupplierReturnItem;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Numeric;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * No update or delete method exists on purpose: a debit note is created, then at most voided.
 *
 * line_total = round(quantity * unit_cost, 2); the return that completes a purchase item takes what is left of its
 * line_total, so all returns of an item never add up to more (or less) than what was billed for it.
 * The VAT of the item follows the same rule, by quantity; the note total is the lines plus their VAT.
 */
class SupplierReturnService
{
    private const QTY = '/^\d{1,11}(\.\d{1,3})?$/';

    public function __construct(
        private AuditService $audit,
        private StockWriter $stock,
        private PurchaseService $purchases,
        private SupplierBalance $balance,
        private UnitConverter $units,
    ) {}

    /**
     * Lenient: bad rows are skipped, nothing is thrown for input problems or written.
     *
     * @return array{lines: array<int, string>, vat_total: string, total: string, due_before: string, due_after: string, advance: bool} lines: purchase_item_id => line total
     */
    public function preview(int $purchaseId, array $items, User $by): array
    {
        Gate::forUser($by)->authorize('supplier_return.create');
        $purchase = Purchase::find($purchaseId);
        $due = $purchase ? $this->balance->for([$purchase->supplier_id])[$purchase->supplier_id]['due'] : '0.00';
        $lines = $vat = [];
        if ($purchase?->status === 'active') {
            [$byId, $prior] = $this->context($purchase, false);
            foreach ($items as $row) {
                $id = (int) ($row['purchase_item_id'] ?? 0);
                $qty = trim((string) ($row['quantity'] ?? ''));
                if (! isset($byId[$id]) || isset($lines[$id]) || ! preg_match(self::QTY, $qty) || bccomp($qty, '0', 3) <= 0
                    || bccomp($qty, $this->remaining($byId[$id], $prior[$id]), 3) > 0) {
                    continue;
                }
                $lines[$id] = $this->lineTotal($byId[$id], $qty, $prior[$id]);
                $vat[$id] = $this->lineVat($byId[$id], $qty, $prior[$id]);
            }
        }
        $vatTotal = $this->sum($vat);
        $total = bcadd($this->sum($lines), $vatTotal, 2);
        $after = bcsub($due, $total, 2);

        return ['lines' => $lines, 'vat_total' => $vatTotal, 'total' => $total, 'due_before' => $due, 'due_after' => $after, 'advance' => bccomp($after, '0', 2) < 0];
    }

    /** @return array<int, array{purchased:string, returned:string, remaining:string, in_stock:string}> by purchase_item_id, in the purchased unit, active notes only */
    public function returnable(Purchase $purchase, User $by): array
    {
        Gate::forUser($by)->authorize('supplier_return.create');
        [$byId, $prior] = $this->context($purchase, false);
        $lots = StockLot::whereIn('purchase_item_id', array_keys($byId))->pluck('quantity', 'purchase_item_id');
        $out = [];
        foreach ($byId as $id => $item) {
            $out[$id] = [
                'purchased' => bcadd((string) $item->quantity, '0', 3), 'returned' => $prior[$id]['qty'],
                'remaining' => $this->remaining($item, $prior[$id]), 'in_stock' => $this->units->fromBase($item->unit, (string) ($lots[$id] ?? '0')),
            ];
        }

        return $out;
    }

    public function create(SupplierReturnData $d, User $by): SupplierReturn
    {
        Gate::forUser($by)->authorize('supplier_return.create');
        $token = $d->idempotencyToken ?: null;
        if ($token && ($existing = SupplierReturn::where('idempotency_token', $token)->first())) {
            return $existing->load('items'); // double submit
        }

        $date = trim($d->date) === '' ? now()->toDateString() : trim($d->date);
        $reason = ($r = trim((string) $d->reason)) === '' ? null : $r;
        $err = [];
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $err['date'] = __('supplier_returns.errors.date_invalid');
        } elseif ($date > now()->toDateString()) {
            $err['date'] = __('supplier_returns.errors.future_date');
        }
        if ($reason !== null && mb_strlen($reason) > 255) {
            $err['reason'] = __('supplier_returns.errors.reason_too_long');
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        try {
            return DB::transaction(fn () => $this->insert($d, $date, $reason, $token, $by));
        } catch (UniqueConstraintViolationException $e) {
            if ($token && ($existing = SupplierReturn::where('idempotency_token', $token)->first())) {
                return $existing->load('items'); // lost the race to a parallel click
            }
            throw $e;
        }
    }

    public function void(SupplierReturn $n, string $reason, User $by): SupplierReturn
    {
        Gate::forUser($by)->authorize('supplier_return.void');
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('supplier_returns.errors.reason_required')]);
        }
        if (mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => __('supplier_returns.errors.reason_too_long')]);
        }

        return DB::transaction(function () use ($n, $reason, $by) {
            Purchase::lockForUpdate()->findOrFail($n->purchase_id); // same first lock as create() and the purchase void
            $fresh = SupplierReturn::lockForUpdate()->findOrFail($n->id);
            if ($fresh->status === 'void') {
                throw new SupplierReturnRuleException('supplier_returns.errors.already_void');
            }
            $items = $fresh->items()->with('purchaseItem.unit')->get();
            foreach ($items as $item) {
                $lot = StockLot::where('purchase_item_id', $item->purchase_item_id)->firstOrFail();
                $this->stock->restore($lot, bcadd((string) $item->base_qty, '0', 3), 'adjustment', $fresh, 'Void '.$fresh->return_no);
            }
            $fresh->markVoided($reason, $by->id);
            foreach ($items->pluck('purchaseItem.unit.product_id')->unique() as $productId) {
                $this->purchases->recomputeCost((int) $productId);
            }
            $this->audit->record(AuditAction::SUPPLIER_RETURN_VOIDED, $fresh, ['status' => 'active'], ['status' => 'void'] + $this->auditValues($fresh), $reason);
            $n->setRawAttributes($fresh->getAttributes(), true);

            return $n;
        });
    }

    /** filters: q (debit note no), supplier_id, status, from, to (inclusive). */
    public function search(array $filters, User $by, int $perPage = 25): LengthAwarePaginator
    {
        Gate::forUser($by)->authorize('purchase.view');
        $q = trim((string) ($filters['q'] ?? ''));

        return SupplierReturn::with(['supplier:id,code,name', 'purchase:id,purchase_no'])
            ->when($q !== '', fn ($w) => $w->where('return_no', 'like', "%$q%"))
            ->when(! empty($filters['supplier_id']), fn ($w) => $w->where('supplier_id', $filters['supplier_id']))
            ->when(in_array($filters['status'] ?? '', ['active', 'void'], true), fn ($w) => $w->where('status', $filters['status']))
            ->when(! empty($filters['from']), fn ($w) => $w->whereDate('return_date', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($w) => $w->whereDate('return_date', '<=', $filters['to']))
            ->orderByDesc('return_date')->orderByDesc('id')->paginate($perPage);
    }

    public function find(int|string $idOrNo, User $by): SupplierReturn
    {
        Gate::forUser($by)->authorize('purchase.view');
        $w = SupplierReturn::with([
            'supplier', 'purchase:id,purchase_no,vat_mode_snapshot', 'creator:id,name', 'voider:id,name',
            'items.purchaseItem.unit.product' => fn ($q) => $q->withTrashed()->select(Product::PUBLIC_COLUMNS),
        ]);

        return is_int($idOrNo) || ctype_digit($idOrNo) ? $w->findOrFail((int) $idOrNo) : $w->where('return_no', $idOrNo)->firstOrFail();
    }

    private function insert(SupplierReturnData $d, string $date, ?string $reason, ?string $token, User $by): SupplierReturn
    {
        $purchase = Purchase::lockForUpdate()->find($d->purchaseId);
        if (! $purchase || $purchase->status === 'void') {
            throw ValidationException::withMessages(['purchase_id' => __('supplier_returns.errors.'.($purchase ? 'purchase_void' : 'purchase_not_found'))]);
        }
        if ($date < $purchase->purchase_date->toDateString()) {
            throw ValidationException::withMessages(['date' => __('supplier_returns.errors.before_purchase')]);
        }
        [$byId, $prior] = $this->context($purchase, true);
        $lots = StockLot::whereIn('purchase_item_id', array_keys($byId))->orderBy('id')->lockForUpdate()->get()->keyBy('purchase_item_id');

        $err = [];
        $lines = [];
        foreach (array_values($d->items) as $n => $row) {
            $id = (int) ($row['purchase_item_id'] ?? 0);
            $qty = trim((string) ($row['quantity'] ?? ''));
            if ($qty === '' || (preg_match(self::QTY, $qty) && bccomp($qty, '0', 3) === 0)) {
                continue; // an untouched row
            }
            $item = $byId[$id] ?? null;
            if (! $item || isset($lines[$id])) {
                $err["items.$n.purchase_item_id"] = __('supplier_returns.errors.item_invalid');

                continue;
            }
            if (! preg_match(self::QTY, $qty)) {
                $err["items.$n.quantity"] = __('supplier_returns.errors.quantity_invalid');

                continue;
            }
            $qty = bcadd($qty, '0', 3);
            $base = $this->units->toBase($item->unit, $qty);
            $name = $item->unit->product->name_bn ?: $item->unit->product->name_en;
            $remaining = $this->remaining($item, $prior[$id]);
            $inLot = (string) ($lots[$id]->quantity ?? '0');
            if (bccomp($qty, $remaining, 3) > 0) {
                $err["items.$n.quantity"] = __('supplier_returns.errors.exceeds_returnable', ['item' => $name, 'remaining' => $this->show($remaining)]);
            } elseif (bccomp($base, '0', 3) <= 0) {
                $err["items.$n.quantity"] = __('supplier_returns.errors.quantity_invalid');
            } elseif (bccomp($inLot, $base, 3) < 0) { // these very goods were already sold or moved
                $err["items.$n.quantity"] = __('supplier_returns.errors.lot_short', ['item' => $name, 'lot' => Numeric::format($lots[$id]->id ?? '-'), 'available' => $this->show($this->units->fromBase($item->unit, $inLot))]);
            } else {
                $lines[$id] = ['quantity' => $qty, 'base_qty' => $base, 'line_total' => $this->lineTotal($item, $qty, $prior[$id]), 'vat_amount' => $this->lineVat($item, $qty, $prior[$id])];
            }
        }
        if (! $lines && ! $err) {
            $err['items'] = __('supplier_returns.errors.no_items');
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        $vatTotal = $this->sum(array_column($lines, 'vat_amount'));
        $note = SupplierReturn::create([
            'return_no' => 'DN-'.str_pad((string) NumberAllocator::next('supplier_return'), 6, '0', STR_PAD_LEFT), // inside the transaction: a rollback gives the number back
            'supplier_id' => $purchase->supplier_id, 'purchase_id' => $purchase->id, 'return_date' => $date,
            'vat_total' => $vatTotal, 'total' => bcadd($this->sum(array_column($lines, 'line_total')), $vatTotal, 2), 'status' => 'active', 'reason' => $reason,
            'created_by' => $by->id, 'idempotency_token' => $token,
        ]);
        foreach ($lines as $id => $line) {
            SupplierReturnItem::create(['supplier_return_id' => $note->id, 'purchase_item_id' => $id, 'unit_cost' => bcadd((string) $byId[$id]->unit_cost, '0', 4)] + $line);
            $this->stock->issue($byId[$id]->unit->product, $line['base_qty'], 'supplier_return', $note, null, false, $lots[$id]);
        }
        foreach (array_unique(array_map(fn ($id) => $byId[$id]->unit->product_id, array_keys($lines))) as $productId) {
            $this->purchases->recomputeCost((int) $productId);
        }
        $this->audit->record(AuditAction::SUPPLIER_RETURN_CREATED, $note, [], $this->auditValues($note), $reason);

        return $note->load('items');
    }

    /**
     * Purchase items by id (locked when asked) and what active notes already returned of each.
     *
     * @return array{0: array<int, PurchaseItem>, 1: array<int, array{qty:string, total:string, vat:string}>}
     */
    private function context(Purchase $purchase, bool $lock): array
    {
        $items = PurchaseItem::where('purchase_id', $purchase->id)->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())
            ->with(['unit.product' => fn ($q) => $q->withTrashed()])->get()->keyBy('id');
        $prior = $items->map(fn () => ['qty' => '0.000', 'total' => '0.00', 'vat' => '0.00'])->all();
        $rows = DB::table('supplier_return_items as ri')->join('supplier_returns as r', 'r.id', '=', 'ri.supplier_return_id')
            ->where('r.status', 'active')->whereIn('ri.purchase_item_id', $items->keys())->groupBy('ri.purchase_item_id')
            ->selectRaw('ri.purchase_item_id as id, sum(ri.quantity) as q, sum(ri.line_total) as t, sum(ri.vat_amount) as v')->get();
        foreach ($rows as $r) {
            $prior[$r->id] = ['qty' => bcadd((string) $r->q, '0', 3), 'total' => bcadd((string) $r->t, '0', 2), 'vat' => bcadd((string) $r->v, '0', 2)];
        }

        return [$items->all(), $prior];
    }

    /** @param array{qty:string, total:string} $prior */
    private function remaining(PurchaseItem $item, array $prior): string
    {
        return bcsub((string) $item->quantity, $prior['qty'], 3);
    }

    /** @param array{qty:string, total:string} $prior */
    private function lineTotal(PurchaseItem $item, string $qty, array $prior): string
    {
        $left = bcsub((string) $item->line_total, $prior['total'], 2);
        if (bccomp($qty, $this->remaining($item, $prior), 3) === 0) {
            return $left;
        }
        $line = AverageCost::round(bcmul($qty, (string) $item->unit_cost, 7), 2);

        return bccomp($line, $left, 2) > 0 ? $left : $line;
    }

    /** @param array{qty:string, total:string, vat:string} $prior */
    private function lineVat(PurchaseItem $item, string $qty, array $prior): string
    {
        $left = bcsub((string) $item->vat_amount, $prior['vat'], 2);
        if (bccomp($qty, $this->remaining($item, $prior), 3) === 0) {
            return $left;
        }
        $vat = AverageCost::round(bcdiv(bcmul((string) $item->vat_amount, $qty, 6), (string) $item->quantity, 6), 2);

        return bccomp($vat, $left, 2) > 0 ? $left : $vat;
    }

    /** @param array<int, string> $amounts */
    private function sum(array $amounts): string
    {
        return array_reduce($amounts, fn ($c, $a) => bcadd($c, $a, 2), '0.00');
    }

    /** Quantity for a message: no trailing zeros, digits in the user's language. */
    private function show(string $qty): string
    {
        return Numeric::format(rtrim(rtrim($qty, '0'), '.') ?: '0');
    }

    /** @return array<string, mixed> */
    private function auditValues(SupplierReturn $n): array
    {
        return ['return_no' => $n->return_no, 'total' => (string) $n->total, 'supplier_id' => $n->supplier_id, 'purchase_no' => Purchase::whereKey($n->purchase_id)->value('purchase_no')];
    }
}
