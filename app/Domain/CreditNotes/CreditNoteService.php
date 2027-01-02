<?php

namespace App\Domain\CreditNotes;

use App\Domain\Invoices\NumberAllocator;
use App\Domain\Purchases\AverageCost;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Stock\InsufficientStock;
use App\Domain\Stock\StockWriter;
use App\Models\CreditNote;
use App\Models\CreditNoteItem;
use App\Models\Damage;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Numeric;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * No update or delete method exists on purpose: a credit note is created, then at most voided.
 *
 * CREDIT FORMULA (InvoiceService stores the invoice-level discount only inside invoices.total; item.line_total already
 * carries the line discount):
 *   invoiceDiscount = sum(item.line_total) - invoice.total
 *   net_i           = round(cum_i * total / sum) - round(cum_{i-1} * total / sum)   (cum = running sum of line_total in id order,
 *                     half-up, so sum of all net_i equals invoice.total exactly = what the retailer was billed)
 *   credit          = round(net * quantity / item.quantity, 2)            for a partial return
 *   credit          = net - sum(earlier active credits of that item)       for the return that completes the item (remainder rule)
 * and never more than net - earlier credits, so total credit over all returns never exceeds what the retailer paid.
 * base_qty follows the same partial / remainder rule (3 dp).
 *
 * VAT (spec 024): taken from the original item, round(vat_amount * returned base / base_qty, 2), remainder rule as above. With prices that
 * include VAT the credit already holds it. Otherwise `total` above means invoice.total - invoice.vat_total and the VAT is added on top.
 */
class CreditNoteService
{
    private const QTY = '/^\d{1,11}(\.\d{1,3})?$/';

    public function __construct(
        private AuditService $audit,
        private StockWriter $stock,
        private RetailerBalance $balance,
    ) {}

    /** Lenient: bad rows are skipped, nothing is thrown for input problems or written. */
    public function preview(int $invoiceId, array $items, User $by): array
    {
        Gate::forUser($by)->authorize('credit_note.create');
        $inv = Invoice::find($invoiceId);
        $due = $inv ? ($this->balance->for([$inv->retailer_id])[$inv->retailer_id]['due'] ?? '0.00') : '0.00';
        $lines = [];
        $subtotal = $vatTotal = '0.00';
        if ($inv && $inv->status === 'active') {
            [$byId, $net, $prior] = $this->context($inv, false);
            foreach ($items as $row) {
                $id = (int) ($row['invoice_item_id'] ?? 0);
                $qty = trim((string) ($row['quantity'] ?? ''));
                $it = $byId[$id] ?? null;
                if (! $it || isset($lines[$id]) || ! preg_match(self::QTY, $qty) || bccomp($qty, '0', 3) <= 0) {
                    continue;
                }
                $qty = bcadd($qty, '0', 3);
                if (bccomp(bcadd($prior[$id]['qty'], $qty, 3), bcadd((string) $it->quantity, '0', 3), 3) > 0) {
                    continue;
                }
                [$credit, $base, $vat] = $this->line($it, $qty, $net[$id], $prior[$id]);
                $lines[$id] = ['invoice_item_id' => $id, 'credit' => $credit, 'base_qty' => $base, 'vat' => $vat];
                $subtotal = bcadd($subtotal, $credit, 2);
                $vatTotal = bcadd($vatTotal, $vat, 2);
            }
        }
        $total = $inv?->prices_include_vat ? $subtotal : bcadd($subtotal, $vatTotal, 2);

        return ['lines' => array_values($lines), 'subtotal' => $subtotal, 'vat_total' => $vatTotal, 'vat_included' => (bool) $inv?->prices_include_vat, 'total' => $total, 'due_before' => $due, 'due_after' => bcsub($due, $total, 2), 'advance' => bccomp(bcsub($due, $total, 2), '0', 2) < 0];
    }

    /** @return list<array{invoice_item_id:int, sold:string, returned:string, remaining:string}> quantities in the sold unit, active notes only */
    public function returnable(Invoice $inv, User $by): array
    {
        Gate::forUser($by)->any(['credit_note.create', 'credit_note.view']) || Gate::forUser($by)->authorize('credit_note.create');
        [$byId, , $prior] = $this->context($inv, false);
        $out = [];
        foreach ($byId as $id => $it) {
            $sold = bcadd((string) $it->quantity, '0', 3);
            $out[] = ['invoice_item_id' => $id, 'sold' => $sold, 'returned' => $prior[$id]['qty'], 'remaining' => bcsub($sold, $prior[$id]['qty'], 3)];
        }

        return $out;
    }

    public function create(CreditNoteData $d, User $by): CreditNote
    {
        Gate::forUser($by)->authorize('credit_note.create');
        $token = $d->idempotencyToken ?: null;
        if ($token && ($existing = CreditNote::where('idempotency_token', $token)->first())) {
            return $existing->load('items'); // double submit
        }

        $date = trim($d->date) === '' ? now()->toDateString() : trim($d->date);
        $reason = ($r = trim((string) $d->reason)) === '' ? null : $r;
        $err = [];
        if (! $this->isDate($date)) {
            $err['date'] = __('credit_notes.errors.date_invalid');
        } elseif ($date > now()->toDateString()) {
            $err['date'] = __('credit_notes.errors.future_date');
        }
        if ($reason !== null && mb_strlen($reason) > 255) {
            $err['reason'] = __('credit_notes.errors.reason_too_long');
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        try {
            return DB::transaction(fn () => $this->insert($d, $date, $reason, $token, $by));
        } catch (UniqueConstraintViolationException $e) {
            if ($token && ($existing = CreditNote::where('idempotency_token', $token)->first())) {
                return $existing->load('items'); // lost the race to a parallel click
            }
            throw $e;
        }
    }

    public function void(CreditNote $n, string $reason, User $by): CreditNote
    {
        Gate::forUser($by)->authorize('credit_note.void');
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('credit_notes.errors.reason_required')]);
        }
        if (mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => __('credit_notes.errors.reason_too_long')]);
        }

        return DB::transaction(function () use ($n, $reason, $by) {
            $fresh = CreditNote::lockForUpdate()->findOrFail($n->id);
            if ($fresh->status === 'void') {
                throw new CreditNoteRuleException('credit_notes.errors.already_void');
            }
            $items = CreditNoteItem::where('credit_note_id', $fresh->id)->orderBy('id')->with('invoiceItem.unit')->get();
            foreach ($items->where('restock', 'restock') as $ci) {
                $product = Product::withTrashed()->findOrFail($ci->invoiceItem->unit->product_id);
                $lot = $ci->invoiceItem->stock_lot_id ? StockLot::findOrFail($ci->invoiceItem->stock_lot_id) : null;
                try {
                    $this->stock->issue($product, bcadd((string) $ci->base_qty, '0', 3), 'adjustment', $fresh, 'Void '.$fresh->credit_note_no, false, $lot);
                } catch (InsufficientStock $e) {
                    throw new CreditNoteRuleException('credit_notes.errors.stock_taken', ['product' => $product->name_bn ?: $product->name_en, 'short' => $e->short]);
                }
            }
            Damage::where('credit_note_id', $fresh->id)->update(['voided_at' => now()]);
            $fresh->markVoided($reason, $by->id);
            $this->audit->record(
                AuditAction::CREDIT_NOTE_VOIDED, $fresh, ['status' => 'active'],
                ['status' => 'void', 'credit_note_no' => $fresh->credit_note_no, 'total' => (string) $fresh->total, 'retailer_id' => $fresh->retailer_id, 'invoice_no' => Invoice::whereKey($fresh->invoice_id)->value('invoice_no')],
                $reason,
            );
            $n->setRawAttributes($fresh->getAttributes(), true);

            return $n;
        });
    }

    /** filters: q (credit note no), retailer_id, status, from, to (inclusive). */
    public function search(array $filters, User $by, int $perPage = 50): LengthAwarePaginator
    {
        Gate::forUser($by)->authorize('credit_note.view');
        $q = trim((string) ($filters['q'] ?? ''));

        return CreditNote::with(['retailer:id,code,shop_name', 'invoice:id,invoice_no', 'creator:id,name'])
            ->when($q !== '', fn ($w) => $w->where('credit_note_no', 'like', '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%'))
            ->when(! empty($filters['retailer_id']), fn ($w) => $w->where('retailer_id', $filters['retailer_id']))
            ->when(in_array($filters['status'] ?? '', ['active', 'void'], true), fn ($w) => $w->where('status', $filters['status']))
            ->when(! empty($filters['from']), fn ($w) => $w->whereDate('note_date', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($w) => $w->whereDate('note_date', '<=', $filters['to']))
            ->orderByDesc('note_date')->orderByDesc('id')->paginate($perPage);
    }

    /** cost_at_sale is never selected unless $by can product.view_cost. */
    public function find(int|string $idOrNo, User $by): CreditNote
    {
        Gate::forUser($by)->authorize('credit_note.view');
        $cost = Gate::forUser($by)->allows('product.view_cost');
        $w = CreditNote::with([
            'retailer', 'invoice:id,invoice_no,vat_mode_snapshot,prices_include_vat', 'creator:id,name', 'voider:id,name', 'items',
            'items.invoiceItem' => fn ($q) => $cost ? $q : $q->select(InvoiceItem::PUBLIC_COLUMNS),
            'items.invoiceItem.unit.product' => fn ($q) => $cost ? $q->withTrashed() : $q->withTrashed()->select(Product::PUBLIC_COLUMNS),
        ]);

        $note = is_int($idOrNo) || ctype_digit($idOrNo) ? $w->findOrFail((int) $idOrNo) : $w->where('credit_note_no', $idOrNo)->firstOrFail();
        if ($cost) { // restocked or damaged goods valued at the sale cost; only for product.view_cost users
            foreach ($note->items as $it) {
                $it->cost_total = bcmul((string) $it->invoiceItem->cost_at_sale, (string) $it->base_qty, 2);
            }
        }

        return $note;
    }

    private function insert(CreditNoteData $d, string $date, ?string $reason, ?string $token, User $by): CreditNote
    {
        $inv = Invoice::lockForUpdate()->findOrFail($d->invoiceId);
        if ($inv->status === 'void') {
            throw ValidationException::withMessages(['invoice_id' => __('credit_notes.errors.invoice_void')]);
        }
        [$byId, $net, $prior] = $this->context($inv, true);

        $err = [];
        $lines = [];
        foreach (array_values($d->items) as $n => $row) {
            $id = (int) ($row['invoice_item_id'] ?? 0);
            $qty = trim((string) ($row['quantity'] ?? ''));
            $mode = $row['restock'] ?? 'restock';
            if ($qty === '' || (preg_match(self::QTY, $qty) && bccomp($qty, '0', 3) === 0)) {
                continue; // an untouched row
            }
            $it = $byId[$id] ?? null;
            if (! $it || isset($lines[$id])) {
                $err["items.$n.invoice_item_id"] = __('credit_notes.errors.item_invalid');
            } elseif (! preg_match(self::QTY, $qty)) {
                $err["items.$n.quantity"] = __('credit_notes.errors.quantity_invalid');
            } elseif (! in_array($mode, ['restock', 'damage'], true)) {
                $err["items.$n.restock"] = __('credit_notes.errors.mode_invalid');
            } else {
                $qty = bcadd($qty, '0', 3);
                $remaining = bcsub(bcadd((string) $it->quantity, '0', 3), $prior[$id]['qty'], 3);
                if (bccomp($qty, $remaining, 3) > 0) {
                    $name = $it->unit->product->name_bn ?: $it->unit->product->name_en;
                    $err["items.$n.quantity"] = __('credit_notes.errors.exceeds_returnable', ['item' => $name, 'remaining' => Numeric::format(rtrim(rtrim($remaining, '0'), '.') ?: '0')]);
                } else {
                    [$credit, $base, $vat] = $this->line($it, $qty, $net[$id], $prior[$id]);
                    $lines[$id] = ['item' => $it, 'quantity' => $qty, 'credit' => $credit, 'base' => $base, 'vat' => $vat, 'mode' => $mode];
                }
            }
        }
        if (! $lines && ! $err) {
            $err['items'] = __('credit_notes.errors.no_items');
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        $subtotal = array_reduce($lines, fn ($c, $l) => bcadd($c, $l['credit'], 2), '0.00');
        $vatTotal = array_reduce($lines, fn ($c, $l) => bcadd($c, $l['vat'], 2), '0.00');
        $total = $inv->prices_include_vat ? $subtotal : bcadd($subtotal, $vatTotal, 2);
        $serial = NumberAllocator::next('credit_note'); // inside the transaction: a rollback gives the number back
        $no = 'CN-'.str_pad((string) $serial, 6, '0', STR_PAD_LEFT);
        $note = CreditNote::create([
            'credit_note_no' => $no, 'retailer_id' => $inv->retailer_id, 'invoice_id' => $inv->id, 'note_date' => $date,
            'subtotal' => $subtotal, 'vat_total' => $vatTotal, 'total' => $total, 'status' => 'active', 'reason' => $reason,
            'created_by' => $by->id, 'idempotency_token' => $token,
        ]);

        foreach ($lines as $l) {
            /** @var InvoiceItem $it */
            $it = $l['item'];
            CreditNoteItem::create([
                'credit_note_id' => $note->id, 'invoice_item_id' => $it->id, 'quantity' => $l['quantity'], 'base_qty' => $l['base'],
                'unit_price' => bcadd((string) $it->unit_price, '0', 2), 'vat_amount' => $l['vat'], 'line_total' => $l['credit'], 'restock' => $l['mode'],
            ]);
            $cost = bcadd((string) $it->cost_at_sale, '0', 4);
            if ($l['mode'] === 'restock') {
                if ($it->stock_lot_id) {
                    $this->stock->restore(StockLot::findOrFail($it->stock_lot_id), $l['base'], 'return_in', $note);
                } else { // no original lot: a new lot at the sale cost, no expiry
                    $this->stock->receive(Product::withTrashed()->findOrFail($it->unit->product_id), $l['base'], null, 'return_in', $note, $cost);
                }
            } else { // the goods never re-enter stock: only the loss is recorded
                Damage::create([
                    'damage_date' => $date, 'product_id' => $it->unit->product_id, 'stock_lot_id' => $it->stock_lot_id, 'quantity' => $l['base'],
                    'unit_cost' => $cost, 'reason' => 'other', 'note' => 'Return from '.$no, 'credit_note_id' => $note->id, 'created_by' => $by->id,
                ]);
            }
        }

        return $note->load('items');
    }

    /**
     * Invoice items (keyed by id, locked when asked), net paid per item, and the earlier active returns per item.
     *
     * @return array{0: Collection<int, InvoiceItem>, 1: array<int,string>, 2: array<int, array{qty:string, credit:string, base:string, vat:string}>}
     */
    private function context(Invoice $inv, bool $lock): array
    {
        $items = InvoiceItem::where('invoice_id', $inv->id)->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->with('unit.product')->get()->keyBy('id');
        $sum = $items->reduce(fn ($c, $i) => bcadd($c, (string) $i->line_total, 2), '0.00');
        $total = $inv->prices_include_vat ? bcadd((string) $inv->total, '0', 2) : bcsub((string) $inv->total, (string) $inv->vat_total, 2);
        $net = [];
        $cum = '0.00';
        $prev = '0.00';
        foreach ($items as $id => $i) {
            $cum = bcadd($cum, (string) $i->line_total, 2);
            $r = bccomp($sum, '0', 2) > 0 ? AverageCost::round(bcdiv(bcmul($cum, $total, 6), $sum, 6), 2) : '0.00';
            $net[$id] = bcsub($r, $prev, 2);
            $prev = $r;
        }

        $prior = $items->map(fn () => ['qty' => '0.000', 'credit' => '0.00', 'base' => '0.000', 'vat' => '0.00'])->all();
        $rows = DB::table('credit_note_items as ci')->join('credit_notes as c', 'c.id', '=', 'ci.credit_note_id')
            ->where('c.status', 'active')->whereIn('ci.invoice_item_id', $items->keys())->groupBy('ci.invoice_item_id')
            ->selectRaw('ci.invoice_item_id as id, sum(ci.quantity) as q, sum(ci.line_total) as l, sum(ci.base_qty) as b, sum(ci.vat_amount) as v')->get();
        foreach ($rows as $r) {
            $prior[$r->id] = ['qty' => bcadd((string) $r->q, '0', 3), 'credit' => bcadd((string) $r->l, '0', 2), 'base' => bcadd((string) $r->b, '0', 3), 'vat' => bcadd((string) $r->v, '0', 2)];
        }

        return [$items->all(), $net, $prior];
    }

    /** @return array{0:string, 1:string, 2:string} credit (2 dp), base_qty (3 dp) and VAT (2 dp) for returning $qty now; see the class comment. */
    private function line(InvoiceItem $it, string $qty, string $net, array $prior): array
    {
        $sold = bcadd((string) $it->quantity, '0', 3);
        $baseSold = bcadd((string) $it->base_qty, '0', 3);
        $leftCredit = bccomp(bcsub($net, $prior['credit'], 2), '0', 2) > 0 ? bcsub($net, $prior['credit'], 2) : '0.00';
        $leftBase = bccomp(bcsub($baseSold, $prior['base'], 3), '0', 3) > 0 ? bcsub($baseSold, $prior['base'], 3) : '0.000';

        $leftVat = bcsub((string) $it->vat_amount, $prior['vat'], 2);

        if (bccomp(bcadd($prior['qty'], $qty, 3), $sold, 3) === 0) { // the return that completes the item takes the remainder
            return [$leftCredit, $leftBase, $leftVat];
        }
        $credit = AverageCost::round(bcdiv(bcmul($net, $qty, 6), $sold, 6), 2);
        $base = AverageCost::round(bcdiv(bcmul($baseSold, $qty, 6), $sold, 6), 3);

        $base = bccomp($base, $leftBase, 3) > 0 ? $leftBase : $base;
        $vat = AverageCost::round(bcdiv(bcmul((string) $it->vat_amount, $base, 6), $baseSold, 6), 2);

        return [bccomp($credit, $leftCredit, 2) > 0 ? $leftCredit : $credit, $base, bccomp($vat, $leftVat, 2) > 0 ? $leftVat : $vat];
    }

    private function isDate(string $s): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && checkdate((int) substr($s, 5, 2), (int) substr($s, 8, 2), (int) substr($s, 0, 4));
    }
}
