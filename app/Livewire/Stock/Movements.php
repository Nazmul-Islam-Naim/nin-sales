<?php

namespace App\Livewire\Stock;

// contract: 011-stock v1

use App\Domain\Stock\StockMovementQuery;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockCount;
use App\Models\SupplierReturn;
use App\Models\User;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Movements extends Component
{
    use UiHelpers;
    use WithPagination;

    public const TYPES = ['opening', 'purchase', 'purchase_void', 'sale', 'sale_void', 'return_in', 'supplier_return', 'damage', 'adjustment'];

    public const SOURCES = ['purchase', 'stock_count', 'damage', 'invoice', 'credit_note', 'supplier_return'];

    #[Url(except: '')]
    public string $productId = '';

    public string $productName = '';

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $source = '';

    #[Url(except: '')]
    public string $dateFrom = '';

    #[Url(except: '')]
    public string $dateTo = '';

    public function mount(): void
    {
        $this->authorize('stock.view');
        if (ctype_digit($this->productId)) { // arrives from ?productId=
            $this->pickProduct((int) $this->productId);
        }
    }

    protected function afterPick(): void
    {
        $this->resetPage();
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['type', 'source', 'dateFrom', 'dateTo'], true)) {
            $this->resetPage();
        }
    }

    public function render(StockMovementQuery $query): View
    {
        $this->authorize('stock.view');
        $user = auth()->user();
        $page = $query->search([
            'product_id' => ctype_digit($this->productId) ? (int) $this->productId : null,
            'type' => in_array($this->type, self::TYPES, true) ? $this->type : null,
            'ref_type' => in_array($this->source, self::SOURCES, true) ? $this->source : null,
            'from' => $this->dateFrom ?: null,
            'to' => $this->dateTo ?: null,
        ], 50);
        $list = $page->getCollection();
        // Names and links for this page only: three small lookups, no per-row queries.
        $ref = fn (string $t) => $list->where('ref_type', $t)->pluck('ref_id')->unique()->all();

        return view('livewire.stock.movements', [
            'page' => $page,
            'products' => Product::query()->whereIn('id', $list->pluck('product_id')->unique())->get(['id', 'sku', 'name_bn', 'name_en'])->keyBy('id'),
            'users' => User::query()->whereIn('id', $list->pluck('created_by')->unique())->pluck('name', 'id'),
            'purchaseNos' => Purchase::query()->whereIn('id', $ref('purchase'))->pluck('purchase_no', 'id'),
            'invoiceNos' => Invoice::query()->whereIn('id', $ref('invoice'))->pluck('invoice_no', 'id'),
            'returnNos' => SupplierReturn::query()->whereIn('id', $ref('supplier_return'))->pluck('return_no', 'id'),
            'canInvoice' => $user->can('invoice.view'),
            'countDates' => StockCount::query()->whereIn('id', $ref('stock_count'))->pluck('count_date', 'id'),
            'canPurchase' => $user->can('purchase.view'),
            'canCount' => $user->can('stock.adjust'),
            'canDamage' => $user->can('damage.create'),
            'suggest' => $this->productResults(),
            'filtered' => $this->productId !== '' || $this->type !== '' || $this->source !== '' || $this->dateFrom !== '' || $this->dateTo !== '',
        ])->extends('layouts.app')->layoutData(['title' => __('stock.title.movements')]);
    }
}
