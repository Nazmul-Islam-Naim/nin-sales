<?php

namespace App\Domain\Reports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sales figures over non-void documents. Net sales never contain VAT. Callers check the permission.
 * An invoice-level discount lives only in invoices.total, so product figures share it over the lines in proportion.
 * Line totals hold VAT only on documents whose prices include it (spec 024).
 */
class SalesQuery
{
    /** @return array{invoices:int, gross:string, discount:string, vat:string, net_sales:string, returns:string, net:string, collected:string} */
    public function summary(Period $p): array
    {
        $i = $this->invoices($p)->selectRaw('count(*) as n, sum(subtotal) as gross, sum(discount_total) as discount, sum(vat_total) as vat, sum(total - vat_total) as net')->first();
        $returns = self::money($this->creditNotes($p)->sum(DB::raw('total - vat_total')));
        $net = self::money($i->net);

        return [
            'invoices' => (int) $i->n, 'gross' => self::money($i->gross), 'discount' => self::money($i->discount), 'vat' => self::money($i->vat), 'net_sales' => $net,
            'returns' => $returns, 'net' => bcsub($net, $returns, 2), 'collected' => self::money($this->payments($p)->sum('amount')),
        ];
    }

    /** @return array<string, string> day => net sales after returns, every day of the period present */
    public function netByDay(Period $p): array
    {
        $out = array_fill_keys($p->days(), '0.00');
        foreach ($this->invoices($p)->selectRaw('date(invoice_date) as d, sum(total - vat_total) as v')->groupByRaw('date(invoice_date)')->get() as $r) {
            $out[$r->d] = self::money($r->v);
        }
        foreach ($this->creditNotes($p)->selectRaw('date(note_date) as d, sum(total - vat_total) as v')->groupByRaw('date(note_date)')->get() as $r) {
            $out[$r->d] = bcsub($out[$r->d], self::money($r->v), 2);
        }

        return $out;
    }

    /**
     * Days without any document are left out.
     *
     * @return array<string, array{invoices:int, gross:string, discount:string, vat:string, net_sales:string, returns:string, net:string, collected:string}> day => figures, oldest first
     */
    public function byDay(Period $p): array
    {
        $blank = ['invoices' => 0, 'gross' => '0.00', 'discount' => '0.00', 'vat' => '0.00', 'net_sales' => '0.00', 'returns' => '0.00', 'net' => '0.00', 'collected' => '0.00'];
        $out = [];
        foreach ($this->invoices($p)->selectRaw('date(invoice_date) as d, count(*) as n, sum(subtotal) as gross, sum(discount_total) as discount, sum(vat_total) as vat, sum(total - vat_total) as net')->groupByRaw('date(invoice_date)')->get() as $r) {
            $out[$r->d] = ['invoices' => (int) $r->n, 'gross' => self::money($r->gross), 'discount' => self::money($r->discount), 'vat' => self::money($r->vat), 'net_sales' => self::money($r->net)] + $blank;
        }
        foreach ($this->creditNotes($p)->selectRaw('date(note_date) as d, sum(total - vat_total) as v')->groupByRaw('date(note_date)')->get() as $r) {
            $out[$r->d] = ['returns' => self::money($r->v)] + ($out[$r->d] ?? $blank);
        }
        foreach ($this->payments($p)->selectRaw('date(paid_on) as d, sum(amount) as v')->groupByRaw('date(paid_on)')->get() as $r) {
            $out[$r->d] = ['collected' => self::money($r->v)] + ($out[$r->d] ?? $blank);
        }
        ksort($out);

        return array_map(fn (array $d) => ['net' => bcsub($d['net_sales'], $d['returns'], 2)] + $d, $out);
    }

    /**
     * Cost is only selected on request; the caller decides who may ask for it.
     *
     * @return Collection<int, object{product_id:int, name_en:string, name_bn:?string, qty:string, value:string, returned_qty:string, returned:string, net:string, cost?:string}> highest net value first
     */
    public function byProduct(Period $p, ?int $limit = null, bool $withCost = false): Collection
    {
        $lines = DB::table('invoice_items')->join('invoices as x', 'x.id', '=', 'invoice_items.invoice_id')->where('x.status', 'active')->where('x.discount_total', '>', 0); // the others need no sharing, and leaving them out halves the time
        $lines = $p->on($lines, 'x.invoice_date')->groupBy('invoice_id')->selectRaw('invoice_id, sum(line_total) as s');
        $sold = $p->on(DB::table('invoice_items as ii')->join('invoices as i', 'i.id', '=', 'ii.invoice_id')->where('i.status', 'active'), 'i.invoice_date')
            ->leftJoinSub($lines, 'l', 'l.invoice_id', '=', 'i.id')->groupBy('ii.product_unit_id')
            ->selectRaw('ii.product_unit_id, sum(ii.base_qty) as qty, sum(case when l.s is null then ii.line_total when l.s = 0 then 0 when i.prices_include_vat = 1 then ii.line_total * 1.0 * i.total / l.s else ii.line_total * 1.0 * (i.total - i.vat_total) / l.s end - case when i.prices_include_vat = 1 then ii.vat_amount else 0 end) as v, sum(ii.cost_at_sale * ii.base_qty) as c');
        $sold = DB::query()->fromSub($sold, 's')->join('product_units as u', 'u.id', '=', 's.product_unit_id')->groupBy('u.product_id')->selectRaw('u.product_id, sum(s.qty) as qty, sum(s.v) as v, sum(s.c) as c')->get(); // units are few, so they join after the long list is added up
        $back = $p->on(DB::table('credit_note_items as ci')->join('credit_notes as n', 'n.id', '=', 'ci.credit_note_id')->where('n.status', 'active'), 'n.note_date')
            ->join('invoice_items as ii', 'ii.id', '=', 'ci.invoice_item_id')->join('invoices as i', 'i.id', '=', 'n.invoice_id')->join('product_units as u', 'u.id', '=', 'ii.product_unit_id')->groupBy('u.product_id')
            ->selectRaw('u.product_id, sum(ci.base_qty) as qty, sum(ci.line_total - case when i.prices_include_vat = 1 then ci.vat_amount else 0 end) as v, sum(ii.cost_at_sale * ci.base_qty) as c')->get()->keyBy('product_id');

        $rows = $sold->pluck('product_id')->merge($back->keys())->unique()->map(function ($id) use ($sold, $back, $withCost) {
            $s = $sold->firstWhere('product_id', $id);
            $b = $back->get($id);
            $value = self::money($s->v ?? 0);
            $returned = self::money($b->v ?? 0);
            $row = [
                'product_id' => (int) $id, 'qty' => self::qty($s->qty ?? 0), 'value' => $value, 'returned_qty' => self::qty($b->qty ?? 0), 'returned' => $returned, 'net' => bcsub($value, $returned, 2),
            ];

            return (object) ($withCost ? $row + ['cost' => bcsub(self::money($s->c ?? 0), self::money($b->c ?? 0), 2)] : $row);
        })->sort(fn ($a, $b) => bccomp($b->net, $a->net, 2) ?: $a->product_id <=> $b->product_id)->values();
        $rows = $limit ? $rows->take($limit) : $rows;
        $names = DB::table('products')->whereIn('id', $rows->pluck('product_id'))->get(['id', 'name_en', 'name_bn'])->keyBy('id');

        return $rows->each(function (object $r) use ($names) {
            $r->name_en = $names[$r->product_id]->name_en;
            $r->name_bn = $names[$r->product_id]->name_bn;
        });
    }

    /** @return Collection<int, object{retailer_id:int, code:string, shop_name:string, invoices:int, value:string, returned:string, net:string, paid:string, due_change:string}> highest net value first; due_change contains VAT; shops that only paid are left out of a top list */
    public function byRetailer(Period $p, ?int $limit = null): Collection
    {
        $sum = fn (Builder $q, string $expr, string $full) => $q->groupBy('retailer_id')->selectRaw("retailer_id, count(*) as n, sum($expr) as v, sum($full) as t")->get()->keyBy('retailer_id');
        $sold = $sum($this->invoices($p), 'total - vat_total', 'total');
        $back = $sum($this->creditNotes($p), 'total - vat_total', 'total');
        $paid = $sum($this->payments($p), 'amount', 'amount');
        $rows = $sold->keys()->merge($back->keys())->merge($limit ? [] : $paid->keys())->unique()->map(function ($id) use ($sold, $back, $paid) {
            $value = self::money($sold[$id]->v ?? 0);
            $returned = self::money($back[$id]->v ?? 0);

            $received = self::money($paid[$id]->v ?? 0);

            return (object) ['retailer_id' => (int) $id, 'invoices' => (int) ($sold[$id]->n ?? 0), 'value' => $value, 'returned' => $returned, 'net' => bcsub($value, $returned, 2), 'paid' => $received,
                'due_change' => bcsub(bcsub(self::money($sold[$id]->t ?? 0), self::money($back[$id]->t ?? 0), 2), $received, 2)];
        })->sort(fn ($a, $b) => bccomp($b->net, $a->net, 2) ?: $a->retailer_id <=> $b->retailer_id)->values();
        $rows = $limit ? $rows->take($limit) : $rows;
        $names = DB::table('retailers')->whereIn('id', $rows->pluck('retailer_id'))->get(['id', 'code', 'shop_name'])->keyBy('id');

        return $rows->each(function (object $r) use ($names) {
            $r->code = $names[$r->retailer_id]->code;
            $r->shop_name = $names[$r->retailer_id]->shop_name;
        });
    }

    public function invoices(Period $p): Builder
    {
        return $p->on(DB::table('invoices')->where('status', 'active'), 'invoice_date');
    }

    public function creditNotes(Period $p): Builder
    {
        return $p->on(DB::table('credit_notes')->where('status', 'active'), 'note_date');
    }

    public function payments(Period $p): Builder
    {
        return $p->on(DB::table('payments')->where('status', 'active'), 'paid_on');
    }

    public static function money(mixed $v): string
    {
        return number_format((float) $v, 2, '.', '');
    }

    private static function qty(mixed $v): string
    {
        return number_format((float) $v, 3, '.', '');
    }
}
