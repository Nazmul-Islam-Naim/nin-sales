<?php

namespace App\Livewire\Quotations;

// spec: 030-inbox-and-quotation

use App\Domain\Quotations\QuotationService;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public const STATES = ['open', 'expired', 'ordered', 'cancelled'];

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $state = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(QuotationService $svc): View
    {
        $this->authorize('quotation.view');

        return view('livewire.quotations.index', [
            'quotations' => $svc->search(['q' => $this->search, 'state' => in_array($this->state, self::STATES, true) ? $this->state : ''], auth()->user()),
            'canCreate' => auth()->user()->can('quotation.create'),
            'filtered' => $this->search !== '' || $this->state !== '',
        ])->extends('layouts.app')->layoutData(['title' => __('quotations.title')]);
    }
}
