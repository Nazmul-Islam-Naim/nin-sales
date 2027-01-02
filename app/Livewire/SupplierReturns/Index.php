<?php

namespace App\Livewire\SupplierReturns;

// spec: 018-supplier-return-debit-note

use App\Domain\SupplierReturns\SupplierReturnService;
use App\Models\Supplier;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use UiHelpers, WithPagination;

    #[Url(except: '')]
    public string $q = '';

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
        if (in_array($name, ['q', 'supplier', 'dateFrom', 'dateTo', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function render(SupplierReturnService $svc): View
    {
        $this->authorize('purchase.view');
        $u = auth()->user();
        $page = $svc->search([
            'q' => trim($this->q) ?: null,
            'supplier_id' => ctype_digit($this->supplier) ? (int) $this->supplier : null,
            'from' => $this->dateFrom ?: null,
            'to' => $this->dateTo ?: null,
            'status' => in_array($this->status, ['active', 'void'], true) ? $this->status : null,
        ], $u, 25);

        return view('livewire.supplier-returns.index', [
            'notes' => $page,
            'suppliers' => Supplier::withTrashed()->orderBy('name')->pluck('name', 'id'),
            'canCreate' => $u->can('supplier_return.create'),
            'filtered' => $this->q !== '' || $this->supplier !== '' || $this->dateFrom !== '' || $this->dateTo !== '' || $this->status !== '',
        ])->extends('layouts.app')->layoutData(['title' => __('supplier_returns.title.index')]);
    }
}
