<?php

namespace App\Domain\Vat;

use App\Domain\Purchases\AverageCost;
use App\Models\VatCategory;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/** All VAT arithmetic (spec 024): decimal strings, half-up to 2 places per line; a document total is the sum of its rounded lines. */
class VatService
{
    public function __construct(private TaxSettings $tax) {}

    /** The rate in force on the date, or null when the category is exempt or has no rate yet. */
    public function rateFor(VatCategory $category, CarbonInterface $date): ?string
    {
        if ($category->is_exempt) {
            return null;
        }
        $row = $category->rates->first(fn ($r) => $r->effective_from->toDateString() <= $date->toDateString()); // newest first

        return $row ? (string) $row->rate : null;
    }

    /**
     * Sales VAT. Only registered mode charges any: off and turnover return zero lines.
     *
     * @param  array<int|string, array{net:string, category_id:?int}>  $lines  net = after the line discount
     */
    public function calculateLines(array $lines, string $invoiceDiscount, CarbonInterface $date): VatResult
    {
        $blank = ['vat_category_name' => null, 'vat_rate' => '0.00', 'vat_amount' => '0.00'];
        if (! $this->tax->isRegistered()) {
            return new VatResult(array_map(fn () => $blank, $lines), '0.00');
        }
        $categories = $this->categories(array_column($lines, 'category_id'));
        $shares = $this->shareDiscount(array_map(fn ($l) => $l['net'], $lines), $invoiceDiscount);
        $out = [];
        $total = '0.00';
        foreach ($lines as $k => $line) {
            $category = $categories->get($line['category_id'] ?? 0);
            $rate = $category ? ($this->rateFor($category, $date) ?? '0.00') : '0.00';
            $vat = $this->vatOn(bcsub($line['net'], $shares[$k], 2), $rate, $this->tax->pricesIncludeVat());
            $out[$k] = ['vat_category_name' => $category?->name, 'vat_rate' => $rate, 'vat_amount' => $vat];
            $total = bcadd($total, $vat, 2);
        }

        return new VatResult($out, $total);
    }

    /**
     * Sales rates for a screen that adds up in the browser; null unless registered.
     *
     * @param  list<?int>  $categoryIds
     * @return array<int, string>|null category id => rate
     */
    public function salesRates(array $categoryIds, CarbonInterface $date): ?array
    {
        return $this->tax->isRegistered() ? $this->categories($categoryIds)->map(fn (VatCategory $c) => $this->rateFor($c, $date) ?? '0.00')->all() : null;
    }

    /** VAT on (exclusive) or inside (inclusive) an amount. */
    public function vatOn(string $amount, string $rate, bool $included = false): string
    {
        return AverageCost::round(bcdiv(bcmul($amount, $rate, 6), $included ? bcadd('100', $rate, 2) : '100', 8), 2);
    }

    /**
     * Purchase VAT suggested per line; the user may change it to match the supplier's invoice. Zero when the mode is off.
     *
     * @param  array<int|string, array{net:string, category_id:?int}>  $lines
     * @return array<int|string, string>
     */
    public function suggestPurchaseVat(array $lines, CarbonInterface $date): array
    {
        if (! $this->tax->isOn()) {
            return array_map(fn () => '0.00', $lines);
        }
        $categories = $this->categories(array_column($lines, 'category_id'));

        return array_map(function ($l) use ($categories, $date) {
            $category = $categories->get($l['category_id'] ?? 0);

            return $this->vatOn($l['net'], $category ? ($this->rateFor($category, $date) ?? '0') : '0');
        }, $lines);
    }

    /** Inclusive prices already hold the VAT; exclusive prices get it added. */
    public function invoiceTotal(string $afterDiscount, string $vatTotal, bool $included): string
    {
        return $included ? $afterDiscount : bcadd($afterDiscount, $vatTotal, 2);
    }

    /**
     * Split in proportion to value, the remainder on the last line. Many tiny lines can push that remainder outside the last
     * line's own value; then the split follows the running total instead, which also adds up exactly and always stays in range.
     *
     * @param  array<int|string, string>  $nets
     * @return array<int|string, string>
     */
    public function shareDiscount(array $nets, string $discount): array
    {
        $sum = array_reduce($nets, fn ($c, $n) => bcadd($c, $n, 2), '0.00');
        if (bccomp($sum, '0', 2) <= 0 || bccomp($discount, '0', 2) <= 0) {
            return array_map(fn () => '0.00', $nets);
        }
        $part = fn (string $value) => AverageCost::round(bcdiv(bcmul($value, $discount, 6), $sum, 8), 2);
        $last = array_key_last($nets);
        $left = bcadd($discount, '0', 2);
        $shares = [];
        foreach ($nets as $k => $net) {
            $shares[$k] = $k === $last ? $left : $part($net);
            $left = bcsub($left, $shares[$k], 2);
        }
        if (bccomp($shares[$last], '0', 2) >= 0 && bccomp($shares[$last], $nets[$last], 2) <= 0) {
            return $shares;
        }

        $running = $before = '0.00';
        foreach ($nets as $k => $net) {
            $running = bcadd($running, $net, 2);
            $shares[$k] = bcsub($part($running), $before, 2);
            $before = $part($running);
        }

        return $shares;
    }

    /** 1 July to 30 June, e.g. 2026-2027. */
    public static function fiscalYear(CarbonInterface $date): string
    {
        $start = $date->month >= 7 ? $date->year : $date->year - 1;

        return $start.'-'.($start + 1);
    }

    /** @return Collection<int, VatCategory> by id */
    private function categories(array $ids): Collection
    {
        return VatCategory::with('rates')->whereIn('id', array_unique(array_filter($ids)))->get()->keyBy('id');
    }
}
