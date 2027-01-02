<?php

namespace App\Domain\Reports\Types;

use App\Domain\Deliveries\DeliveryAccess;
use App\Domain\Reports\Column;
use App\Domain\Reports\Report;
use App\Domain\Reports\ReportFilter;
use App\Domain\Reports\ReportResult;
use App\Domain\Reports\ReportTable;
use App\Domain\Reports\SalesQuery;
use App\Models\Delivery;
use Carbon\Carbon;

/** J9. Deliveries by status, driver and courier, and everything still open. A driver gets only their own, without money. */
class DeliveryReport extends Report
{
    public function __construct(private DeliveryAccess $access) {}

    public function key(): string
    {
        return 'delivery';
    }

    public function group(): string
    {
        return 'sales';
    }

    public function permissions(): array
    {
        return ['report.delivery'];
    }

    private const METHODS = ['own', 'courier', 'pickup'];

    public function filters(): array
    {
        return ['date' => self::options('date', ['created', 'trip'])];
    }

    public function run(ReportFilter $f): ReportResult
    {
        $money = ! $this->access->restricted($f->by);
        $base = fn () => $this->access->scopeDeliveries(Delivery::query(), $f->by)->leftJoin('delivery_trips as t', 't.id', '=', 'deliveries.trip_id')->leftJoin('users as u', 'u.id', '=', 't.driver_user_id')->toBase();
        $column = $f->get('date') === 'trip' ? 't.trip_date' : 'deliveries.created_at';
        $inPeriod = fn () => $f->period->on($base(), $column);

        $status = [];
        foreach ($inPeriod()->groupBy('deliveries.status', 'deliveries.method')->selectRaw('deliveries.status, deliveries.method, count(*) as n')->get() as $r) {
            $status[$r->status] ??= ['status' => __("deliveries.status.{$r->status}")] + array_fill_keys([...self::METHODS, 'deliveries'], 0);
            $status[$r->status][$r->method] += (int) $r->n;
            $status[$r->status]['deliveries'] += (int) $r->n;
        }
        $status = array_values(array_filter(array_map(fn (string $s) => $status[$s] ?? null, ['pending', 'packed', 'on_the_way', 'delivered', 'cancelled'])));

        $counts = "count(*) as n, sum(case when deliveries.status = 'delivered' then 1 else 0 end) as done";
        $drivers = $inPeriod()->where('deliveries.status', '!=', 'cancelled')->whereNotNull('deliveries.trip_id')->groupByRaw('coalesce(u.name, t.driver_name)')->selectRaw("coalesce(u.name, t.driver_name) as driver, count(distinct t.id) as trips, $counts")->orderByDesc('n')->get()
            ->map(fn (object $r) => ['driver' => $r->driver, 'trips' => (int) $r->trips, 'deliveries' => (int) $r->n, 'delivered' => (int) $r->done])->all();
        $couriers = $inPeriod()->where('deliveries.status', '!=', 'cancelled')->where('deliveries.method', 'courier')->groupBy('deliveries.courier_name')->selectRaw("deliveries.courier_name, sum(deliveries.courier_fee) as fee, $counts")->orderByDesc('n')->get()
            ->map(fn (object $r) => ['courier' => $r->courier_name, 'deliveries' => (int) $r->n, 'delivered' => (int) $r->done] + ($money ? ['fee' => SalesQuery::money($r->fee)] : []))->all();

        $open = $base()->join('invoices as i', 'i.id', '=', 'deliveries.invoice_id')->join('retailers as r', 'r.id', '=', 'i.retailer_id')->whereIn('deliveries.status', ['pending', 'packed', 'on_the_way'])
            ->orderBy('deliveries.created_at')->orderBy('deliveries.id')->get(['deliveries.id', 'i.invoice_no', 'r.shop_name', 'deliveries.status', 'deliveries.method', 'deliveries.created_at', 't.trip_no'])
            ->map(fn (object $d) => [
                'invoice' => ['v' => $d->invoice_no, 'url' => $f->url('delivery.view', "/deliveries/{$d->id}")], 'retailer' => $d->shop_name, 'status' => __("deliveries.status.{$d->status}"), 'method' => __("deliveries.method.{$d->method}"),
                'trip' => $d->trip_no, 'date' => $d->created_at, 'age' => (int) Carbon::parse($d->created_at)->startOfDay()->diffInDays(today()),
            ])->all();

        $method = fn (string $m) => new Column($m, 'int', __("deliveries.method.$m"));

        return new ReportResult([
            new ReportTable('status', [new Column('status'), ...array_map($method, self::METHODS), new Column('deliveries', 'int')], $status, ReportTable::sum($status, [...self::METHODS, 'deliveries']), __('reports.tables.by_status'), false),
            new ReportTable('drivers', [new Column('driver'), new Column('trips', 'int'), new Column('deliveries', 'int'), new Column('delivered', 'int')], $drivers, ReportTable::sum($drivers, ['trips', 'deliveries', 'delivered']), __('reports.tables.by_driver')),
            new ReportTable('couriers', [new Column('courier'), new Column('deliveries', 'int'), new Column('delivered', 'int'), ...($money ? [new Column('fee', 'money')] : [])], $couriers, ReportTable::sum($couriers, ['deliveries', 'delivered', ...($money ? ['fee'] : [])]), __('reports.tables.by_courier')),
            new ReportTable('open', [new Column('invoice'), new Column('retailer'), new Column('status'), new Column('method'), new Column('trip'), new Column('date', 'date'), new Column('age', 'int')], $open, [], __('reports.tables.open')),
        ], [__('reports.notes.delivery')]);
    }
}
