<?php

namespace App\Livewire\CreditNotes;

// contract: 014-retailer-return-credit-note v1

use App\Domain\CreditNotes\CreditNoteService;
use App\Models\Retailer;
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
    public string $retailer = '';

    #[Url(except: '')]
    public string $dateFrom = '';

    #[Url(except: '')]
    public string $dateTo = '';

    /** '' | active | void */
    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('credit_note.view');
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['q', 'retailer', 'dateFrom', 'dateTo', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function render(CreditNoteService $svc): View
    {
        $this->authorize('credit_note.view');
        $u = auth()->user();
        $page = $svc->search([
            'q' => trim($this->q) ?: null,
            'retailer_id' => ctype_digit($this->retailer) ? (int) $this->retailer : null,
            'from' => $this->dateFrom ?: null,
            'to' => $this->dateTo ?: null,
            'status' => in_array($this->status, ['active', 'void'], true) ? $this->status : null,
        ], $u, 25);

        return view('livewire.credit-notes.index', [
            'notes' => $page,
            'retailers' => Retailer::withTrashed()->orderBy('shop_name')->pluck('shop_name', 'id'),
            'invoiceNos' => \App\Models\Invoice::whereIn('id', collect($page->items())->pluck('invoice_id')->unique())->pluck('invoice_no', 'id'),
            'canCreate' => $u->can('credit_note.create'),
            'filtered' => $this->q !== '' || $this->retailer !== '' || $this->dateFrom !== '' || $this->dateTo !== '' || $this->status !== '',
        ])->extends('layouts.app')->layoutData(['title' => __('credit_notes.title.index')]);
    }
}
