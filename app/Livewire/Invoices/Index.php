<?php

namespace App\Livewire\Invoices;

// contract: 012-order-and-invoice v1

use App\Domain\Invoices\InvoiceService;
use App\Models\Retailer;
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
    public string $retailer = '';

    #[Url(except: '')]
    public string $dateFrom = '';

    #[Url(except: '')]
    public string $dateTo = '';

    /** '' | active | void */
    #[Url(except: '')]
    public string $status = '';

    #[Url(except: false)]
    public bool $overLimit = false;

    public function mount(): void
    {
        $this->authorize('invoice.view');
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'retailer', 'dateFrom', 'dateTo', 'status', 'overLimit'], true)) {
            $this->resetPage();
        }
    }

    public function render(InvoiceService $svc): View
    {
        $this->authorize('invoice.view');
        $page = $svc->search([
            'q' => trim($this->search),
            'retailer_id' => ctype_digit($this->retailer) ? (int) $this->retailer : null,
            'from' => $this->dateFrom ?: null,
            'to' => $this->dateTo ?: null,
            'status' => in_array($this->status, ['active', 'void'], true) ? $this->status : null,
            'over_limit' => $this->overLimit,
        ], 25);

        return view('livewire.invoices.index', [
            'invoices' => $page,
            'names' => Retailer::withTrashed()->orderBy('shop_name')->pluck('shop_name', 'id'),
            'canCreate' => auth()->user()->can('invoice.create'),
            'filtered' => $this->search !== '' || $this->retailer !== '' || $this->dateFrom !== '' || $this->dateTo !== '' || $this->status !== '' || $this->overLimit,
        ])->extends('layouts.app')->layoutData(['title' => __('invoices.title.index')]);
    }
}
