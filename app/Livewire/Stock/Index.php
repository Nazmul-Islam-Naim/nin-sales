<?php

namespace App\Livewire\Stock;

// contract: 011-stock v1

use App\Domain\Settings\SettingService;
use App\Domain\Stock\StockQuery;
use App\Livewire\Products\Names;
use App\Models\Category;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $categoryId = '';

    /** '' | low | out | expiring | expired */
    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('stock.view');
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'categoryId', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function render(StockQuery $stock, SettingService $settings): View
    {
        $this->authorize('stock.view');
        $user = auth()->user();
        $page = $stock->search([
            'q' => trim($this->search),
            'category_id' => ctype_digit($this->categoryId) ? (int) $this->categoryId : null,
            'status' => in_array($this->status, ['low', 'out', 'expiring', 'expired'], true) ? $this->status : null,
        ], 25);
        $page->getCollection()->load('category:id,name_bn,name_en'); // breakdown() queries units itself, once per row (max 25)
        $rows = $page->getCollection()->map(fn ($p) => [
            'p' => $p,
            'status' => $stock->status($p, (string) $p->stock_qty),
            'breakdown' => $stock->breakdown($p, (string) $p->stock_qty),
        ]);

        return view('livewire.stock.index', [
            'page' => $page,
            'rows' => $rows,
            'value' => $stock->stockValue($user),
            'warnDays' => (int) $settings->int('expiry_warning_days'),
            'categories' => Names::categoryOptions(Category::query()->orderBy('sort_order')->orderBy('name_en')->get(['id', 'parent_id', 'name_bn', 'name_en'])),
            'filtered' => $this->search !== '' || $this->categoryId !== '' || $this->status !== '',
        ])->extends('layouts.app')->layoutData(['title' => __('stock.title.index')]);
    }
}
