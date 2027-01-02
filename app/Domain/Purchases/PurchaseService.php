<?php

namespace App\Domain\Purchases;

use App\Domain\Products\UnitConverter;
use App\Domain\Vat\TaxSettings;
use App\Domain\Vat\VatService;
use App\Models\Account;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Numeric;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** No update or delete method exists on purpose: a purchase is recorded, then at most voided. */
class PurchaseService
{
    public function __construct(
        private AuditService $audit,
        private StockMovementWriter $stock,
        private SupplierPaymentService $payments,
        private UnitConverter $units,
        private PurchaseReturnCheck $returns,
        private VatService $vat,
        private TaxSettings $tax,
    ) {}

    public function record(PurchaseData $d, User $by): Purchase
    {
        Gate::forUser($by)->authorize('purchase.create');
        if ($d->token && ($existing = Purchase::where('idempotency_token', $d->token)->first())) {
            return $existing; // double submit
        }
        $v = $this->validated($d);

        try {
            return DB::transaction(fn () => $this->insert($d, $v, $by));
        } catch (UniqueConstraintViolationException $e) {
            if ($d->token && ($existing = Purchase::where('idempotency_token', $d->token)->first())) {
                return $existing; // lost the race to a parallel click
            }
            throw $e;
        }
    }

    public function void(Purchase $p, string $reason, User $by): Purchase
    {
        Gate::forUser($by)->authorize('purchase.void');
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('purchases.errors.reason_required')]);
        }
        if (mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => __('validation.max.string', ['attribute' => __('validation.attributes.reason'), 'max' => Numeric::format(255)])]);
        }

        return DB::transaction(function () use ($p, $reason, $by) {
            $fresh = Purchase::lockForUpdate()->findOrFail($p->id);
            if ($fresh->status === 'void') {
                throw new PurchaseRuleException('purchases.errors.already_void');
            }
            if ($this->returns->hasActiveReturn($fresh)) {
                throw new PurchaseRuleException('purchases.errors.has_return');
            }

            $items = $fresh->items()->with('unit')->get();
            $short = [];
            foreach ($items->groupBy(fn ($i) => $i->unit->product_id) as $productId => $group) {
                $product = Product::withTrashed()->findOrFail($productId);
                if (bccomp($this->stock->currentStock($product), $group->reduce(fn ($c, $i) => bcadd($c, (string) $i->base_qty, 3), '0'), 3) < 0) {
                    $short[] = $product->name_bn ?: $product->name_en;
                }
            }
            if ($short) {
                throw new PurchaseRuleException('purchases.errors.stock_short', ['products' => implode(', ', $short)]);
            }

            foreach ($items as $i) {
                $this->stock->decrease($i->unit, bcadd((string) $i->base_qty, '0', 3), $i);
            }
            $fresh->update(['status' => 'void', 'void_reason' => $reason, 'voided_by' => $by->id, 'voided_at' => now()]);

            if (bccomp((string) $fresh->paid_amount, '0', 2) > 0
                && ($pay = SupplierPayment::where('purchase_id', $fresh->id)->where('status', 'active')->orderBy('id')->first())) {
                $this->payments->reverseNow($pay, $reason, $by); // the immediate payment is always the first one of the purchase
            }

            foreach ($items->pluck('unit.product_id')->unique() as $productId) {
                $this->recomputeCost((int) $productId);
            }
            $this->audit->record(AuditAction::PURCHASE_VOIDED, $fresh, ['status' => 'active'], ['status' => 'void'], $reason);
            $p->setRawAttributes($fresh->getAttributes(), true);

            return $p;
        });
    }

    /** filters: q (number or supplier invoice no), supplier_id, from, to, status. */
    public function search(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        $q = trim((string) ($filters['q'] ?? ''));

        return Purchase::with('supplier:id,code,name')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('purchase_no', 'like', "%$q%")->orWhere('supplier_invoice_no', 'like', "%$q%")))
            ->when(! empty($filters['supplier_id']), fn ($w) => $w->where('supplier_id', $filters['supplier_id']))
            ->when(! empty($filters['from']), fn ($w) => $w->whereDate('purchase_date', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($w) => $w->whereDate('purchase_date', '<=', $filters['to']))
            ->when(in_array($filters['status'] ?? '', ['active', 'void'], true), fn ($w) => $w->where('status', $filters['status']))
            ->orderByDesc('purchase_date')->orderByDesc('id')->paginate($perPage);
    }

    public function find(int $id): Purchase
    {
        return Purchase::with(['items.unit.product', 'supplier', 'payments.account', 'creator:id,name', 'voider:id,name'])->findOrFail($id);
    }

    /** @return array{supplier: Supplier, rows: list<array<string, mixed>>, subtotal: string, vat_total: string, total: string, paid: string, account: ?Account} */
    private function validated(PurchaseData $d): array
    {
        $err = [];
        $supplier = Supplier::find($d->supplierId);
        if (! $supplier || ! $supplier->is_active) {
            $err['supplier_id'] = __('purchases.errors.supplier_inactive');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $d->date) || ! checkdate((int) substr($d->date, 5, 2), (int) substr($d->date, 8, 2), (int) substr($d->date, 0, 4))) {
            $err['date'] = __('purchases.errors.date_invalid');
        }
        if (mb_strlen((string) $d->supplierInvoiceNo) > 50) {
            $err['supplier_invoice_no'] = __('validation.max.string', ['attribute' => 'supplier_invoice_no', 'max' => Numeric::format(50)]);
        }
        if (mb_strlen((string) $d->note) > 255) {
            $err['note'] = __('validation.max.string', ['attribute' => 'note', 'max' => Numeric::format(255)]);
        }
        if (! $d->items) {
            $err['items'] = __('purchases.errors.no_items');
        }

        $unitRows = ProductUnit::with('product')->whereIn('id', array_filter(array_map(fn ($i) => (int) ($i['product_unit_id'] ?? 0), $d->items)))->get()->keyBy('id');
        $rows = [];
        $subtotal = '0.00';
        foreach (array_values($d->items) as $n => $i) {
            $unit = $unitRows[(int) ($i['product_unit_id'] ?? 0)] ?? null;
            if (! $unit || ! $unit->product || ! $unit->product->is_active) {
                $err["items.$n.product_unit_id"] = __('purchases.errors.product_inactive');

                continue;
            }
            $qty = trim((string) ($i['quantity'] ?? ''));
            $cost = trim((string) ($i['unit_cost'] ?? ''));
            if (! preg_match('/^\d{1,11}(\.\d{1,3})?$/', $qty) || bccomp($qty, '0', 3) <= 0) {
                $err["items.$n.quantity"] = __('purchases.errors.quantity_positive');

                continue;
            }
            if (! preg_match('/^\d{1,10}(\.\d{1,4})?$/', $cost)) {
                $err["items.$n.unit_cost"] = __('purchases.errors.cost_invalid');

                continue;
            }
            $expiry = null;
            if ($unit->product->track_expiry) {
                $expiry = trim((string) ($i['expiry_date'] ?? ''));
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiry) || ! checkdate((int) substr($expiry, 5, 2), (int) substr($expiry, 8, 2), (int) substr($expiry, 0, 4))) {
                    $err["items.$n.expiry_date"] = __('purchases.errors.expiry_required');

                    continue;
                }
            }
            $line = AverageCost::round(bcmul($qty, $cost, 7), 2);
            $subtotal = bcadd($subtotal, $line, 2);
            $rows[$n] = [
                'unit' => $unit, 'quantity' => bcadd($qty, '0', 3), 'unit_cost' => bcadd($cost, '0', 4), 'expiry' => $expiry,
                'base_qty' => $this->units->toBase($unit, $qty),
                'base_cost' => AverageCost::round(bcdiv($cost, (string) $unit->qty_in_base, 8), 4),
                'line_total' => $line,
            ];
        }

        $vatTotal = '0.00';
        $suggested = $this->vat->suggestPurchaseVat(
            array_map(fn ($r) => ['net' => $r['line_total'], 'category_id' => $r['unit']->product->vat_category_id], $rows),
            isset($err['date']) ? now() : Carbon::parse($d->date),
        );
        foreach ($rows as $n => $r) {
            $vat = $this->tax->isOn() ? trim((string) (array_values($d->items)[$n]['vat_amount'] ?? $suggested[$n])) : '0';
            if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/', $vat)) {
                $err["items.$n.vat_amount"] = __('purchases.errors.vat_invalid');

                continue;
            }
            $rows[$n]['vat_amount'] = bcadd($vat, '0', 2);
            $vatTotal = bcadd($vatTotal, $vat, 2);
            if ($this->tax->mode() === 'turnover') { // this VAT cannot be claimed back, so it is part of what the goods cost
                $rows[$n]['base_cost'] = AverageCost::round(bcdiv(bcadd($r['line_total'], $vat, 2), $r['base_qty'], 8), 4);
            }
        }
        $total = bcadd($subtotal, $vatTotal, 2);

        $paid = trim($d->paidAmount) === '' ? '0' : trim($d->paidAmount);
        $account = null;
        if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/', $paid)) {
            $err['paid_amount'] = __('purchases.errors.paid_invalid');
            $paid = '0';
        } elseif (! preg_grep('/^items/', array_keys($err)) && bccomp($paid, $total, 2) > 0) { // a rejected line is missing from $total, so compare only when every line is valid
            $err['paid_amount'] = __('purchases.errors.paid_exceeds_total');
        } elseif (bccomp($paid, '0', 2) > 0) {
            $account = $d->accountId ? Account::find($d->accountId) : Account::where('type', 'cash')->where('is_default', true)->first();
            if (! $account || ! $account->is_active) {
                $err['account_id'] = __('purchases.errors.account_inactive');
            }
        }

        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return ['supplier' => $supplier, 'rows' => $rows, 'subtotal' => $subtotal, 'vat_total' => $vatTotal, 'total' => $total, 'paid' => bcadd($paid, '0', 2), 'account' => $account];
    }

    private function insert(PurchaseData $d, array $v, User $by): Purchase
    {
        $purchase = Purchase::create([
            'purchase_no' => PurchaseNumbers::next('purchase', 'PUR'),
            'supplier_id' => $v['supplier']->id, 'purchase_date' => $d->date,
            'supplier_invoice_no' => ($s = trim((string) $d->supplierInvoiceNo)) === '' ? null : $s,
            'subtotal' => $v['subtotal'], 'vat_total' => $v['vat_total'], 'total' => $v['total'], 'vat_mode_snapshot' => $this->tax->mode(),
            'paid_amount' => $v['paid'], 'status' => 'active',
            'note' => ($n = trim((string) $d->note)) === '' ? null : $n,
            'idempotency_token' => $d->token ?: null, 'created_by' => $by->id,
        ]);

        foreach ($v['rows'] as $r) {
            /** @var ProductUnit $unit */
            $unit = $r['unit'];
            $item = $purchase->items()->create([
                'product_unit_id' => $unit->id, 'quantity' => $r['quantity'], 'base_qty' => $r['base_qty'],
                'unit_cost' => $r['unit_cost'], 'base_unit_cost' => $r['base_cost'], 'vat_amount' => $r['vat_amount'],
                'line_total' => $r['line_total'], 'expiry_date' => $r['expiry'],
            ]);
            $product = Product::lockForUpdate()->findOrFail($unit->product_id);
            $oldStock = $this->stock->currentStock($product); // read BEFORE the increase
            $this->stock->increase($unit, $r['base_qty'], $r['expiry'], $item);
            $this->setCost($product, AverageCost::next($oldStock, $this->cost($product), $r['base_qty'], $r['base_cost']));
        }

        if (bccomp($v['paid'], '0', 2) > 0) {
            $this->payments->store($purchase->supplier_id, $v['paid'], $v['account']->id, $d->date, $purchase->id, null, $by);
        }

        return $purchase;
    }

    /**
     * avg_cost from the opening stock, then the remaining active purchase items in date order (never from audit rows). Goods on an active debit note
     * (spec 018) left at the cost they came in, so they count as never bought: a full return equals a void.
     */
    public function recomputeCost(int $productId): void
    {
        $returned = DB::table('supplier_return_items as ri')->join('supplier_returns as r', 'r.id', '=', 'ri.supplier_return_id')
            ->where('r.status', 'active')->groupBy('ri.purchase_item_id')->selectRaw('ri.purchase_item_id, sum(ri.base_qty) as returned_qty');
        $items = PurchaseItem::query()
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->join('product_units', 'product_units.id', '=', 'purchase_items.product_unit_id')
            ->leftJoinSub($returned, 'ret', 'ret.purchase_item_id', '=', 'purchase_items.id')
            ->where('product_units.product_id', $productId)->where('purchases.status', 'active')
            ->orderBy('purchases.purchase_date')->orderBy('purchases.id')->orderBy('purchase_items.id')
            ->get(['purchase_items.base_qty', 'purchase_items.base_unit_cost', 'ret.returned_qty']);
        $stock = '0';
        $cost = '0';
        $opening = DB::table('stock_movements as m')->join('stock_lots as l', 'l.id', '=', 'm.stock_lot_id')
            ->where('m.product_id', $productId)->where('m.type', 'opening')->orderBy('m.id')->get(['m.quantity', 'l.unit_cost']);
        foreach ($opening as $o) { // opening stock came before every purchase
            $q = bcadd((string) $o->quantity, '0', 3);
            $cost = AverageCost::next($stock, $cost, $q, bcadd((string) $o->unit_cost, '0', 4));
            $stock = bcadd($stock, $q, 3);
        }
        foreach ($items as $i) {
            $q = bcsub((string) $i->base_qty, (string) ($i->returned_qty ?? '0'), 3);
            if (bccomp($q, '0', 3) <= 0) {
                continue;
            }
            $cost = AverageCost::next($stock, $cost, $q, bcadd((string) $i->base_unit_cost, '0', 4));
            $stock = bcadd($stock, $q, 3);
        }
        if (bccomp($stock, '0', 3) <= 0) {
            return; // nothing left to average, avg_cost stays
        }
        $this->setCost(Product::withTrashed()->lockForUpdate()->findOrFail($productId), $cost);
    }

    private function cost(Product $p): string
    {
        return bcadd((string) $p->avg_cost, '0', 4);
    }

    /** avg_cost is never mass-assigned; written here only, with an audit row when it changes. */
    private function setCost(Product $p, string $new): void
    {
        $old = $this->cost($p);
        if (bccomp($old, $new, 4) === 0) {
            return;
        }
        DB::table('products')->where('id', $p->id)->update(['avg_cost' => $new]);
        $this->audit->record(AuditAction::PRODUCT_COST_CHANGED, $p, ['avg_cost' => $old], ['avg_cost' => $new]);
    }
}
