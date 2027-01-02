<?php

namespace App\Domain\Invoices;

use App\Domain\Credit\CreditApprovalNeeded;
use App\Domain\Credit\CreditApprovalService;
use App\Domain\Credit\CreditPolicy;
use App\Domain\Products\UnitConverter;
use App\Domain\Purchases\AverageCost;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Stock\InsufficientStock;
use App\Domain\Stock\StockWriter;
use App\Domain\Vat\TaxSettings;
use App\Domain\Vat\VatService;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Retailer;
use App\Models\StockLot;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Money;
use App\Support\Numeric;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** No update or delete method exists on purpose: an invoice is created, then at most voided. */
class InvoiceService
{
    public function __construct(
        private AuditService $audit,
        private StockWriter $stock,
        private PaymentRecorder $payments,
        private RetailerBalance $balance,
        private UnitConverter $units,
        private InvoiceReturnCheck $returns,
        private InvoiceDeliveryCheck $deliveries,
        private VatService $vat,
        private TaxSettings $tax,
        private CreditPolicy $credit,
        private CreditApprovalService $approvals,
    ) {}

    /** Pure calculation for the order screen: writes nothing, never touches a counter. */
    public function preview(InvoiceData $d, User $by, string $ability = 'invoice.create'): InvoicePreview
    {
        Gate::forUser($by)->authorize($ability);
        $v = $this->validated($d, $by, false);

        return $this->buildPreview($d, $v, $this->snapshot($d->retailerId, $v['total'], $v['paid']), $this->stockCheck($v['rows']), $by);
    }

    /**
     * Every figure an invoice would get, strictly validated, nothing written. For quotations (spec 030); the caller authorizes.
     *
     * @return array<string, mixed>
     */
    public function calculate(InvoiceData $d, User $by): array
    {
        return $this->validated($d, $by, true);
    }

    public function create(InvoiceData $d, User $by): Invoice
    {
        Gate::forUser($by)->authorize('invoice.create');
        if ($d->token && ($existing = Invoice::where('idempotency_token', $d->token)->first())) {
            return $this->withItems($existing, $by); // double submit
        }
        $v = $this->validated($d, $by, true);

        try {
            return DB::transaction(fn () => $this->insert($d, $v, $by));
        } catch (UniqueConstraintViolationException $e) {
            if ($d->token && ($existing = Invoice::where('idempotency_token', $d->token)->first())) {
                return $this->withItems($existing, $by); // lost the race to a parallel click
            }
            throw $e;
        }
    }

    public function void(Invoice $i, string $reason, User $by): Invoice
    {
        Gate::forUser($by)->authorize('invoice.void');
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('invoices.errors.reason_required')]);
        }
        if (mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => __('validation.max.string', ['attribute' => __('validation.attributes.reason'), 'max' => Numeric::format(255)])]);
        }

        return DB::transaction(function () use ($i, $reason, $by) {
            $fresh = Invoice::lockForUpdate()->findOrFail($i->id);
            if ($fresh->status === 'void') {
                throw new InvoiceRuleException('invoices.errors.already_void');
            }
            if ($this->returns->hasActiveCreditNote($fresh)) {
                throw new InvoiceRuleException('invoices.errors.has_credit_note');
            }
            match ($this->deliveries->blocker($fresh)) {
                'cancel_first' => throw new InvoiceRuleException('invoices.errors.cancel_delivery_first'),
                'delivered' => throw new InvoiceRuleException('invoices.errors.delivered_use_credit_note'),
                default => null,
            };

            foreach (InvoiceItem::where('invoice_id', $fresh->id)->orderBy('id')->get() as $item) {
                if ($item->stock_lot_id) {
                    $this->stock->restore(StockLot::findOrFail($item->stock_lot_id), bcadd((string) $item->base_qty, '0', 3), 'sale_void', $fresh);
                }
            }
            if (bccomp((string) $fresh->paid_amount, '0', 2) > 0) {
                $this->payments->reverseForInvoice($fresh, $reason, $by);
            }
            $fresh->update(['status' => 'void', 'void_reason' => $reason, 'voided_by' => $by->id, 'voided_at' => now()]);
            $this->audit->record(AuditAction::INVOICE_VOIDED, $fresh, ['status' => 'active'], ['status' => 'void'], $reason);
            $i->setRawAttributes($fresh->getAttributes(), true);

            return $i;
        });
    }

    /** filters: q (invoice no), retailer_id, from, to, status (active|void), over_limit. No items, so no cost. */
    public function search(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        $q = trim((string) ($filters['q'] ?? ''));

        return Invoice::with('retailer:id,code,shop_name')
            ->when($q !== '', fn ($w) => $w->where('invoice_no', 'like', '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%'))
            ->when(! empty($filters['retailer_id']), fn ($w) => $w->where('retailer_id', $filters['retailer_id']))
            ->when(! empty($filters['from']), fn ($w) => $w->whereDate('invoice_date', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($w) => $w->whereDate('invoice_date', '<=', $filters['to']))
            ->when(in_array($filters['status'] ?? '', ['active', 'void'], true), fn ($w) => $w->where('status', $filters['status']))
            ->when(! empty($filters['over_limit']), fn ($w) => $w->where('over_limit', true))
            ->orderByDesc('invoice_date')->orderByDesc('id')->paginate($perPage);
    }

    /** Items carry no cost_at_sale (and no lot or product cost) unless $by can product.view_cost. */
    public function find(int $id, User $by): Invoice
    {
        Gate::forUser($by)->authorize('invoice.view');

        return $this->withItems(Invoice::findOrFail($id), $by);
    }

    public function findByNo(string $no, User $by): Invoice
    {
        Gate::forUser($by)->authorize('invoice.view');

        return $this->withItems(Invoice::where('invoice_no', $no)->firstOrFail(), $by);
    }

    private function withItems(Invoice $i, User $by): Invoice
    {
        $cost = Gate::forUser($by)->allows('product.view_cost');
        $items = InvoiceItem::where('invoice_id', $i->id)->orderBy('id')
            ->when(! $cost, fn ($q) => $q->select(InvoiceItem::PUBLIC_COLUMNS)) // the column is never read, not just hidden
            ->with([
                'unit.product' => fn ($q) => $cost ? $q->withTrashed() : $q->withTrashed()->select(Product::PUBLIC_COLUMNS),
                'lot:id,product_id,expiry_date', // never lot.unit_cost, it is a cost
            ])->get();

        return $i->load(['retailer', 'creator:id,name', 'voider:id,name'])->setRelation('items', $items);
    }

    /**
     * Validation and every calculation, shared by preview (lenient: bad rows and payment fields are skipped) and create (strict).
     * A forged price is rejected in both.
     *
     * @return array<string, mixed>
     */
    private function validated(InvoiceData $d, User $by, bool $strict): array
    {
        $err = [];
        $hard = [];
        $retailer = Retailer::find($d->retailerId);
        if (! $retailer || ! $retailer->is_active) {
            $err['retailer_id'] = __('invoices.errors.retailer_inactive');
        }
        if (! $this->isDate($d->date)) {
            $err['date'] = __('invoices.errors.date_invalid');
        }
        if (mb_strlen((string) $d->note) > 255) {
            $err['note'] = __('validation.max.string', ['attribute' => 'note', 'max' => Numeric::format(255)]);
        }
        if (! $d->items) {
            $err['items'] = __('invoices.errors.no_items');
        }

        if (! in_array($d->source, ['order', 'pos'], true)) {
            $hard['source'] = __('validation.in', ['attribute' => 'source']);
        }

        $canPrice = Gate::forUser($by)->allows('invoice.change_price');
        $unitRows = ProductUnit::with('product')->whereIn('id', array_filter(array_map(fn ($i) => (int) ($i['product_unit_id'] ?? 0), $d->items)))->get()->keyBy('id');
        $rows = [];
        $subtotal = $lineDisc = $base = '0.00';
        foreach (array_values($d->items) as $n => $i) {
            $unit = $unitRows[(int) ($i['product_unit_id'] ?? 0)] ?? null;
            if (! $unit || ! $unit->product || ! $unit->product->is_active) {
                $err["items.$n.product_unit_id"] = __('invoices.errors.product_inactive');

                continue;
            }
            $qty = trim((string) ($i['quantity'] ?? ''));
            $price = trim((string) ($i['unit_price'] ?? ''));
            $disc = trim((string) ($i['discount_amount'] ?? '')) ?: '0';
            if (! preg_match('/^\d{1,11}(\.\d{1,3})?$/', $qty) || bccomp($qty, '0', 3) <= 0) {
                $err["items.$n.quantity"] = __('invoices.errors.quantity_positive');

                continue;
            }
            if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/', $price)) {
                $err["items.$n.unit_price"] = __('invoices.errors.price_invalid');

                continue;
            }
            $gross = AverageCost::round(bcmul($qty, $price, 5), 2);
            if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/', $disc) || bccomp($disc, $gross, 2) > 0) {
                $err["items.$n.discount_amount"] = __('invoices.errors.discount_invalid');

                continue;
            }
            $list = bcadd((string) $unit->wholesale_price, '0', 2);
            $changed = bccomp($price, $list, 2) !== 0;
            if ($changed && ! $canPrice) {
                $hard["items.$n.unit_price"] = __('invoices.errors.price_forbidden');

                continue;
            }
            $disc = bcadd($disc, '0', 2);
            $lineTotal = bcsub($gross, $disc, 2);
            $subtotal = bcadd($subtotal, $gross, 2);
            $lineDisc = bcadd($lineDisc, $disc, 2);
            $base = bcadd($base, $lineTotal, 2);
            $rows[$n] = [
                'unit' => $unit, 'product' => $unit->product, 'quantity' => bcadd($qty, '0', 3), 'unit_price' => bcadd($price, '0', 2),
                'list_price' => $list, 'mrp' => bcadd((string) $unit->mrp, '0', 2), 'discount' => $disc, 'gross' => $gross,
                'line_total' => $lineTotal, 'base_qty' => $this->units->toBase($unit, $qty), 'changed' => $changed,
            ];
        }

        // Invoice discount: after the line discounts; lines keep their own total and only the VAT base takes a share of it.
        $type = in_array($d->discountType, ['amount', 'percent'], true) ? $d->discountType : null;
        $value = $type ? (trim($d->discountValue) === '' ? '0' : trim($d->discountValue)) : '0';
        $invDisc = '0.00';
        if ($type) {
            if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/', $value) || ($type === 'percent' && bccomp($value, '100', 2) > 0)) {
                $err['discount_value'] = __('invoices.errors.discount_invalid');
                $value = '0';
            } else {
                $invDisc = $type === 'percent' ? AverageCost::round(bcdiv(bcmul($base, $value, 6), '100', 6), 2) : bcadd($value, '0', 2);
                if (bccomp($invDisc, $base, 2) > 0) {
                    $err['discount_value'] = __('invoices.errors.discount_invalid');
                    $invDisc = '0.00';
                }
            }
        }
        $discountTotal = bcadd($lineDisc, $invDisc, 2);
        $vat = $this->vat->calculateLines(
            array_map(fn ($r) => ['net' => $r['line_total'], 'category_id' => $r['product']->vat_category_id], $rows), $invDisc,
            $this->isDate($d->date) ? Carbon::parse($d->date) : now(),
        );
        foreach ($vat->lines as $n => $line) {
            $rows[$n] += $line;
        }
        $included = $this->tax->isRegistered() && $this->tax->pricesIncludeVat();
        $total = $this->vat->invoiceTotal(bcsub($subtotal, $discountTotal, 2), $vat->vatTotal, $included);

        $paid = trim($d->paidAmount) === '' ? '0' : trim($d->paidAmount);
        $account = null;
        if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/', $paid)) {
            $err['paid_amount'] = __('invoices.errors.paid_invalid');
            $paid = '0';
        } elseif (! preg_grep('/^(items|discount_value)/', array_keys($err)) && bccomp($paid, $total, 2) > 0) { // a rejected line is missing from the total
            $err['paid_amount'] = __('invoices.errors.paid_exceeds_total');
        } elseif (bccomp($paid, '0', 2) > 0) {
            if (! $this->payments->isAvailable()) {
                $err['paid_amount'] = __('invoices.errors.payment_unavailable'); // no money data may be half-written
            } else {
                $account = $d->accountId ? Account::find($d->accountId) : Account::where('type', 'cash')->where('is_default', true)->first();
                if (! $account || ! $account->is_active) {
                    $err['account_id'] = __('invoices.errors.account_inactive');
                }
            }
        }

        if ($hard || ($strict && $err)) {
            throw ValidationException::withMessages($hard + $err);
        }

        return [
            'retailer' => $retailer, 'rows' => $rows, 'subtotal' => $subtotal, 'discount_type' => $type, 'discount_value' => bcadd($value, '0', 2),
            'discount_total' => $discountTotal, 'vat_total' => $vat->vatTotal, 'vat_included' => $included, 'total' => $total, 'paid' => bcadd($paid, '0', 2), 'account' => $account, 'count' => count($d->items),
        ];
    }

    /** @return array{due_before:string, limit:string, due_after:string, over:bool} */
    private function snapshot(int $retailerId, string $total, string $paid): array
    {
        $b = $this->balance->for([$retailerId])[$retailerId] ?? null;
        $due = $b['due'] ?? '0.00';
        $limit = $b['credit_limit'] ?? '0.00';
        $after = bcsub(bcadd($due, $total, 2), $paid, 2);

        return ['due_before' => $due, 'limit' => $limit, 'due_after' => $after, 'over' => $b !== null && bccomp($after, $limit, 2) > 0];
    }

    /** @return array<int, array{product: Product, need: string, available: string, short: bool}> by product id; reads without locks, issue() re-checks under lock */
    private function stockCheck(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $id = $r['product']->id;
            $out[$id] ??= ['product' => $r['product'], 'need' => '0.000', 'available' => $this->stock->availableForSale($r['product']), 'short' => false];
            $out[$id]['need'] = bcadd($out[$id]['need'], $r['base_qty'], 3);
            $out[$id]['short'] = bccomp($out[$id]['available'], $out[$id]['need'], 3) < 0;
        }

        return $out;
    }

    private function buildPreview(InvoiceData $d, array $v, array $snap, array $check, User $by): InvoicePreview
    {
        $rows = [];
        for ($n = 0; $n < $v['count']; $n++) {
            $r = $v['rows'][$n] ?? null;
            $c = $r ? $check[$r['product']->id] : null;
            $rows[$n] = [
                'line_total' => $r['line_total'] ?? '0.00', 'base_qty' => $r['base_qty'] ?? '0.000', 'available' => $c['available'] ?? '0.000',
                'short' => $c['short'] ?? false, 'price_changed' => $r['changed'] ?? false,
            ];
        }
        $short = array_values(array_map(fn ($c) => ['name' => $this->name($c['product']), 'available' => $c['available']], array_filter($check, fn ($c) => $c['short'])));

        $below = null;
        if (Gate::forUser($by)->allows('product.view_cost')) { // computed on the server, returned only to cost users
            $below = [];
            foreach ($v['rows'] as $r) {
                $cost = bcadd((string) DB::table('products')->where('id', $r['product']->id)->value('avg_cost'), '0', 4);
                $basePrice = bcdiv($r['unit_price'], (string) $r['unit']->qty_in_base, 6);
                if (bccomp($cost, '0', 4) > 0 && bccomp($basePrice, $cost, 6) < 0) {
                    $below[$r['product']->id] = $this->name($r['product']);
                }
            }
            $below = array_values($below);
        }

        $preview = fn (string $rule) => new InvoicePreview(
            $v['subtotal'], $v['discount_total'], $v['vat_total'], $v['total'], $v['paid'], $snap['due_before'], $snap['limit'], $snap['due_after'],
            $snap['over'], $rows, $short, $below, $v['vat_included'], $rule,
        );
        $rule = $snap['over'] ? $this->credit->ruleFor($by, bcsub($v['total'], $v['paid'], 2)) : 'none';

        return $preview($rule === 'approval' && $this->approvals->usable($d->retailerId, $preview($rule), $by) ? 'approved' : $rule);
    }

    private function insert(InvoiceData $d, array $v, User $by): Invoice
    {
        $this->credit->lock($v['retailer']->id); // must stay the first query
        if ($d->token && $this->credit->mode() !== 'warn' && ($existing = Invoice::where('idempotency_token', $d->token)->first())) {
            return $this->withItems($existing, $by); // the other click of a double click finished while this one waited
        }
        $check = $this->stockCheck($v['rows']);
        if ($short = array_filter($check, fn ($c) => $c['short'])) {
            throw $this->stockShort($short);
        }
        $snap = $this->snapshot($v['retailer']->id, $v['total'], $v['paid']);
        $approval = null;
        if ($snap['over']) {
            $added = bcsub($v['total'], $v['paid'], 2);
            $rule = $this->credit->ruleFor($by, $added);
            if ($rule === 'block') {
                throw new InvoiceRuleException('credit.errors.blocked', ['limit' => Money::format($snap['limit']), 'due' => Money::format($snap['due_after'])]);
            }
            if ($rule === 'approval' && ! $approval = $this->approvals->claim($v['retailer']->id, $added, $snap['due_after'], $by)) {
                throw new CreditApprovalNeeded($this->buildPreview($d, $v, $snap, $check, $by));
            }
            if ($rule === 'confirm' && ! $d->confirmedOverLimit) {
                throw new NeedsConfirmation($this->buildPreview($d, $v, $snap, $check, $by));
            }
        }

        // Inside the transaction: a rollback gives the number back. Registered mode counts per fiscal year, the other modes share one plain counter.
        $year = $this->tax->isRegistered() ? VatService::fiscalYear(Carbon::parse($d->date)) : null;
        $serial = NumberAllocator::next('invoice', (string) $year);
        $invoice = Invoice::create([
            'invoice_no' => 'INV-'.($year ? $year.'-' : '').str_pad((string) $serial, 6, '0', STR_PAD_LEFT), 'fiscal_year' => $year, 'serial' => $serial,
            'retailer_id' => $v['retailer']->id, 'invoice_date' => $d->date, 'source' => $d->source,
            'subtotal' => $v['subtotal'], 'discount_type' => $v['discount_type'], 'discount_value' => $v['discount_value'],
            'discount_total' => $v['discount_total'], 'vat_total' => $v['vat_total'], 'total' => $v['total'], 'paid_amount' => $v['paid'],
            'due_before' => $snap['due_before'], 'credit_limit_snapshot' => $snap['limit'], 'over_limit' => $snap['over'],
            'vat_mode_snapshot' => $this->tax->mode(), 'prices_include_vat' => $v['vat_included'], 'status' => 'active',
            'note' => ($n = trim((string) $d->note)) === '' ? null : $n,
            'idempotency_token' => $d->token ?: null, 'created_by' => $by->id,
        ]);
        $approval && $this->approvals->markUsed($approval, $invoice);

        $costs = [];
        foreach ($v['rows'] as $r) {
            /** @var Product $product */
            $product = $r['product'];
            $costs[$product->id] ??= bcadd((string) DB::table('products')->where('id', $product->id)->value('avg_cost'), '0', 4); // read inside the transaction
            try {
                $touched = $this->stock->issue($product, $r['base_qty'], 'sale', $invoice, null, false, null, true);
            } catch (InsufficientStock $e) { // lost a race: someone sold it between the check and the lock
                throw $this->stockShort([['product' => $product, 'available' => $this->stock->availableForSale($product)]]);
            }

            $gLeft = $r['gross'];
            $dLeft = $r['discount'];
            $vLeft = $r['vat_amount'];
            $first = null;
            foreach ($touched as $k => [$lot, $take]) {
                $last = $k === count($touched) - 1;
                $g = $last ? $gLeft : AverageCost::round(bcdiv(bcmul($r['gross'], $take, 6), $r['base_qty'], 6), 2);
                $disc = $last ? $dLeft : AverageCost::round(bcdiv(bcmul($r['discount'], $take, 6), $r['base_qty'], 6), 2);
                $vat = $last ? $vLeft : AverageCost::round(bcdiv(bcmul($r['vat_amount'], $take, 6), $r['base_qty'], 6), 2);
                $vat = bccomp($vat, $vLeft, 2) > 0 ? $vLeft : $vat;
                $vLeft = bcsub($vLeft, $vat, 2);
                $gLeft = bcsub($gLeft, $g, 2);
                $dLeft = bcsub($dLeft, $disc, 2);
                $item = InvoiceItem::create([
                    'invoice_id' => $invoice->id, 'product_unit_id' => $r['unit']->id, 'stock_lot_id' => $lot->id,
                    'quantity' => bcdiv($take, (string) $r['unit']->qty_in_base, 3), 'base_qty' => $take,
                    'list_price' => $r['list_price'], 'price_source' => $r['changed'] ? 'manual' : 'default', 'unit_price' => $r['unit_price'],
                    'mrp' => $r['mrp'], 'discount_amount' => $disc, 'vat_category_name' => $r['vat_category_name'], 'vat_rate' => $r['vat_rate'], 'vat_amount' => $vat,
                    'cost_at_sale' => $costs[$product->id], 'line_total' => bcsub($g, $disc, 2),
                ]);
                $first ??= $item;
            }
            if ($r['changed'] && $first) {
                $this->audit->record(AuditAction::INVOICE_PRICE_CHANGED, $first, ['unit_price' => $r['list_price']], ['unit_price' => $r['unit_price'], 'invoice_no' => $invoice->invoice_no]);
            }
        }

        if (bccomp($v['paid'], '0', 2) > 0) {
            $this->payments->forInvoice($invoice, $v['paid'], $v['account']->id, $by);
        }

        return $this->withItems($invoice, $by);
    }

    /** @param iterable<array{product: Product, available: string}> $short */
    private function stockShort(iterable $short): InvoiceRuleException
    {
        $list = [];
        foreach ($short as $c) {
            $list[] = __('invoices.errors.stock_short_item', ['name' => $this->name($c['product']), 'available' => Numeric::format(rtrim(rtrim($c['available'], '0'), '.'))]);
        }

        return new InvoiceRuleException('invoices.errors.stock_short', ['products' => implode(', ', $list)]);
    }

    private function name(Product $p): string
    {
        return $p->name_bn ?: $p->name_en;
    }

    private function isDate(string $s): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && checkdate((int) substr($s, 5, 2), (int) substr($s, 8, 2), (int) substr($s, 0, 4));
    }
}
