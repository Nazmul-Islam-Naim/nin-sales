<?php

namespace App\Livewire\Purchases;

// contract: 010-purchase-and-supplier-payment v1

use App\Domain\Purchases\PurchaseService;
use App\Models\Supplier;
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
    public string $supplier = '';

    #[Url(except: '')]
    public string $dateFrom = '';

    #[Url(except: '')]
    public string $dateTo = '';

    /** '' | active | void */
    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('purchase.view');
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'supplier', 'dateFrom', 'dateTo', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function render(PurchaseService $svc): View
    {
        $this->authorize('purchase.view');
        $page = $svc->search([
            'q' => trim($this->search),
            'supplier_id' => ctype_digit($this->supplier) ? (int) $this->supplier : null,
            'from' => $this->dateFrom ?: null,
            'to' => $this->dateTo ?: null,
            'status' => in_array($this->status, ['active', 'void'], true) ? $this->status : null,
        ], 25);

        return view('livewire.purchases.index', [
            'purchases' => $page,
            'names' => Supplier::query()->orderBy('name')->pluck('name', 'id'),
            'canCreate' => auth()->user()->can('purchase.create'),
            'filtered' => $this->search !== '' || $this->supplier !== '' || $this->dateFrom !== '' || $this->dateTo !== '' || $this->status !== '',
        ])->extends('layouts.app')->layoutData(['title' => __('purchases.title.index')]);
    }
}
