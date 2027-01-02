<?php

namespace App\Domain\Reports\Types;

use App\Domain\Reports\Column;
use App\Domain\Reports\Report;
use App\Domain\Reports\ReportFilter;
use App\Domain\Reports\ReportResult;
use App\Domain\Reports\ReportTable;
use App\Domain\Suppliers\SupplierBalance;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;

/** J8. What we owe each supplier now. */
class SupplierDueReport extends Report
{
    public function __construct(private SupplierBalance $balance) {}

    public function key(): string
    {
        return 'supplier-due';
    }

    public function group(): string
    {
        return 'money';
    }

    public function permissions(): array
    {
        return ['report.supplier'];
    }

    public function dated(): bool
    {
        return false;
    }

    public function run(ReportFilter $f): ReportResult
    {
        $suppliers = Supplier::withTrashed()->get(['id', 'name', 'phone'])->keyBy('id');
        $paid = DB::table('supplier_payments')->where('status', 'active')->groupBy('supplier_id')->selectRaw('supplier_id, max(paid_on) as d')->pluck('d', 'supplier_id');
        $bought = DB::table('purchases')->where('status', 'active')->groupBy('supplier_id')->selectRaw('supplier_id, max(purchase_date) as d')->pluck('d', 'supplier_id');
        $rows = [];
        foreach ($this->balance->for($suppliers->keys()->all()) as $id => $b) {
            if (bccomp($b['due'], '0', 2) === 0) {
                continue;
            }
            $owed = bccomp($b['due'], '0', 2) > 0;
            $rows[] = [
                'supplier' => ['v' => $suppliers[$id]->name, 'url' => $f->url('supplier.view', "/suppliers/$id")], 'phone' => $suppliers[$id]->phone, 'due' => $owed ? $b['due'] : '0.00', 'advance' => $owed ? '0.00' : bcmul($b['due'], '-1', 2),
                'last_payment' => $paid[$id] ?? null, 'last_purchase' => $bought[$id] ?? null,
            ];
        }
        usort($rows, fn (array $a, array $b) => bccomp($b['due'], $a['due'], 2));

        return new ReportResult([new ReportTable('main', [
            new Column('supplier'), new Column('phone'), new Column('due', 'money'), new Column('advance', 'money'), new Column('last_payment', 'date'), new Column('last_purchase', 'date'),
        ], $rows, ReportTable::sum($rows, ['due', 'advance']))]);
    }
}
