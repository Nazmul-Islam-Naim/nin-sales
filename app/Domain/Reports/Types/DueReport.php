<?php

namespace App\Domain\Reports\Types;

use App\Domain\Reports\AgingService;
use App\Domain\Reports\Column;
use App\Domain\Reports\Report;
use App\Domain\Reports\ReportFilter;
use App\Domain\Reports\ReportResult;
use App\Domain\Reports\ReportTable;
use App\Domain\Retailers\RetailerBalance;
use App\Models\Area;
use App\Models\Retailer;

/** J3. What each retailer owes now and how old it is. */
class DueReport extends Report
{
    public function __construct(private AgingService $aging, private RetailerBalance $balance) {}

    public function key(): string
    {
        return 'due';
    }

    public function group(): string
    {
        return 'money';
    }

    public function permissions(): array
    {
        return ['report.due'];
    }

    public function dated(): bool
    {
        return false;
    }

    public function filters(): array
    {
        return ['area' => ['' => __('reports.options.area.all')] + Area::orderBy('name')->pluck('name', 'id')->all(), 'min' => null];
    }

    public function run(ReportFilter $f): ReportResult
    {
        $retailers = Retailer::withTrashed()->with(['area' => fn ($q) => $q->withTrashed()])->when($f->get('area') !== '', fn ($q) => $q->where('area_id', $f->get('area')))->get(['id', 'code', 'shop_name', 'phone', 'area_id'])->keyBy('id');
        $balances = $this->balance->for($retailers->keys()->all());
        $aged = $this->aging->forRetailers(today(), null, $balances);
        $rows = [];
        foreach ($balances as $id => $b) {
            $due = $aged[$id]['due'] ?? '0.00';
            $skip = $f->get('min') !== '' ? bccomp($due, $f->get('min'), 2) < 0 : bccomp($b['due'], '0', 2) === 0;
            if ($skip) {
                continue;
            }
            $r = $retailers[$id];
            $rows[] = [
                'retailer' => ['v' => $r->shop_name, 'url' => $f->url('retailer.view', "/retailers/$id")], 'phone' => $r->phone, 'area' => $r->area?->name, 'due' => $due,
                'advance' => bccomp($b['due'], '0', 2) < 0 ? bcmul($b['due'], '-1', 2) : '0.00', 'oldest' => $aged[$id]['oldest'] ?? null,
            ] + ($aged[$id]['buckets'] ?? array_fill_keys(array_keys(AgingService::BUCKETS), null));
        }
        usort($rows, fn (array $a, array $b) => bccomp($b['due'], $a['due'], 2));
        $buckets = array_keys(AgingService::BUCKETS);

        return new ReportResult([new ReportTable('main', [
            new Column('retailer'), new Column('phone'), new Column('area'), new Column('due', 'money'), new Column('advance', 'money'), new Column('oldest', 'date'), ...array_map(fn (string $b) => new Column($b, 'money'), $buckets),
        ], $rows, ReportTable::sum($rows, ['due', 'advance', ...$buckets]))], [__('reports.notes.aging')]);
    }
}
