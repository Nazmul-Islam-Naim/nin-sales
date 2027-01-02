<?php

namespace App\Domain\Reports;

use App\Domain\Retailers\RetailerBalance;
use App\Models\Retailer;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * How old each retailer's due is. Payments are not tied to invoices, so the oldest charge is taken as paid first:
 * what is still owed is then the newest charges that add up to the due. For reading only; it changes no balance.
 */
class AgingService
{
    /** Upper day of each bucket; the last one is open. */
    public const BUCKETS = ['b30' => 30, 'b60' => 60, 'b90' => 90, 'b90p' => null];

    public function __construct(private RetailerBalance $balance) {}

    /**
     * @param  list<int>|null  $retailerIds  null = everyone
     * @param  array<int, array{due:string}>|null  $balances  from RetailerBalance, when the caller already has them
     * @return array<int, array{due:string, oldest:string, buckets:array{b30:string,b60:string,b90:string,b90p:string}}> retailers with a positive due only
     */
    public function forRetailers(Carbon $asOf, ?array $retailerIds = null, ?array $balances = null): array
    {
        $balances ??= $this->balance->for($retailerIds ?? Retailer::withTrashed()->pluck('id')->all());
        $left = [];
        $out = [];
        foreach ($balances as $id => $b) {
            if (bccomp($b['due'], '0', 2) > 0) {
                $left[$id] = $b['due'];
                $out[$id] = ['due' => $b['due'], 'oldest' => '', 'buckets' => array_fill_keys(array_keys(self::BUCKETS), '0.00')];
            }
        }
        if (! $out) {
            return [];
        }
        $from = array_map(fn (?int $days) => $days === null ? '' : $asOf->copy()->subDays($days)->toDateString(), self::BUCKETS); // first day of each bucket; plain text compare keeps long invoice lists fast
        $put = function (int $id, string $date, string $amount) use (&$left, &$out, $from) {
            if ($left[$id] === '0.00') {
                return;
            }
            $take = bccomp($amount, $left[$id], 2) < 0 ? $amount : $left[$id];
            if (bccomp($take, '0', 2) <= 0) {
                return;
            }
            $left[$id] = bcsub($left[$id], $take, 2);
            $key = array_find_key($from, fn (string $start) => $date >= $start);
            $out[$id]['buckets'][$key] = bcadd($out[$id]['buckets'][$key], $take, 2);
            $out[$id]['oldest'] = $date;
        };
        foreach (array_chunk(array_keys($out), 1000) as $chunk) {
            $rows = DB::table('invoices')->where('status', 'active')->whereIn('retailer_id', $chunk)->orderByDesc('invoice_date')->orderByDesc('id')->select(['retailer_id', 'invoice_date', 'total'])->cursor();
            foreach ($rows as $r) {
                $put((int) $r->retailer_id, substr((string) $r->invoice_date, 0, 10), bcadd((string) $r->total, '0', 2));
            }
        }
        foreach (Retailer::withTrashed()->whereIn('id', array_keys(array_filter($left, fn (string $l) => bccomp($l, '0', 2) > 0)))->get(['id', 'opening_date', 'created_at']) as $r) {
            $put($r->id, ($r->opening_date ?? $r->created_at)->toDateString(), $left[$r->id]); // the opening due is the oldest charge
        }

        return $out;
    }
}
