<?php

namespace App\Domain\Reports\Types;

use App\Domain\Reports\Column;
use App\Domain\Reports\Report;
use App\Domain\Reports\ReportFilter;
use App\Domain\Reports\ReportResult;
use App\Domain\Reports\ReportTable;
use App\Models\AuditLog;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Support\AuditAction;

/** J10. Who changed which price, read from the audit log. */
class PriceChangeReport extends Report
{
    public function key(): string
    {
        return 'price-changes';
    }

    public function group(): string
    {
        return 'sales';
    }

    public function permissions(): array
    {
        return ['report.price_changes'];
    }

    public function filters(): array
    {
        return ['in' => self::options('in', ['', 'product', 'invoice'])];
    }

    public function run(ReportFilter $f): ReportResult
    {
        $actions = ['product' => [AuditAction::PRODUCT_PRICE_CHANGED], 'invoice' => [AuditAction::INVOICE_PRICE_CHANGED]];
        $logs = $f->period->on(AuditLog::with('user:id,name')->whereIn('action', $actions[$f->get('in')] ?? array_merge(...array_values($actions))), 'created_at')->orderByDesc('id')->get();
        $items = InvoiceItem::whereIn('id', $logs->where('action', AuditAction::INVOICE_PRICE_CHANGED)->pluck('entity_id'))->get(['id', 'invoice_id', 'product_unit_id'])->keyBy('id');
        $unitIds = $logs->where('action', AuditAction::PRODUCT_PRICE_CHANGED)->pluck('entity_id')->merge($items->pluck('product_unit_id'))->unique();
        $units = ProductUnit::whereIn('id', $unitIds)->get(['id', 'product_id', 'unit_name'])->keyBy('id');
        $products = Product::withTrashed()->whereIn('id', $units->pluck('product_id')->unique())->get(['id', 'name_en', 'name_bn'])->keyBy('id');

        $rows = [];
        foreach ($logs as $log) {
            $item = $log->action === AuditAction::INVOICE_PRICE_CHANGED ? $items->get($log->entity_id) : null;
            $unit = $units->get($item ? $item->product_unit_id : $log->entity_id);
            $product = $unit ? $products->get($unit->product_id) : null;
            foreach (['mrp', 'wholesale_price', 'unit_price'] as $field) {
                if (! array_key_exists($field, $log->new_values ?? [])) {
                    continue;
                }
                $rows[] = [
                    'time' => $log->created_at->toDateTimeString(), 'user' => $log->user?->name, 'product' => $product ? self::name($product)." ({$unit->unit_name})" : null,
                    'record' => $item
                        ? ['v' => $log->new_values['invoice_no'] ?? null, 'url' => $f->url('invoice.view', "/invoices/{$item->invoice_id}")]
                        : ['v' => __('reports.price.product'), 'url' => $product ? $f->url('product.view', "/products/{$product->id}") : null],
                    'price_type' => __("reports.price.$field"), 'old_price' => $log->old_values[$field] ?? null, 'new_price' => $log->new_values[$field], 'reason' => $log->reason,
                ];
            }
        }

        return new ReportResult([new ReportTable('main', [
            new Column('time', 'datetime'), new Column('user'), new Column('product'), new Column('record'), new Column('price_type'), new Column('old_price', 'money'), new Column('new_price', 'money'), new Column('reason'),
        ], $rows)]);
    }
}
