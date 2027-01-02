<?php

namespace App\Livewire\Quotations;

// spec: 030-inbox-and-quotation

use App\Domain\Quotations\QuotationRuleException;
use App\Domain\Quotations\QuotationService;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public int $quotationId = 0;

    public bool $cancelOpen = false;

    public function mount(int $quotation): void
    {
        $this->quotationId = $quotation;
    }

    public function openCancel(): void
    {
        $this->authorize('quotation.create');
        $this->cancelOpen = true;
    }

    public function closeDialog(): void
    {
        $this->cancelOpen = false;
    }

    public function cancel(QuotationService $svc): void
    {
        $this->cancelOpen = false;
        try {
            $svc->cancel($svc->find($this->quotationId, auth()->user()), auth()->user());
        } catch (QuotationRuleException $e) {
            $this->addError('form', __($e->getMessage()));

            return;
        }
        $this->dispatch('toast', type: 'ok', message: __('quotations.cancelled_toast'));
    }

    public function render(QuotationService $svc): View
    {
        $user = auth()->user();
        $q = $svc->find($this->quotationId, $user);

        return view('livewire.quotations.show', [
            'q' => $q,
            'canOrder' => $q->canBeOrdered() && $user->can('invoice.create'),
            'canCreate' => $user->can('quotation.create'),
            'canInbox' => $user->can('inbox.manage'),
            'canInvoice' => $user->can('invoice.view'),
        ])->extends('layouts.app')->layoutData(['title' => $q->quotation_no]);
    }
}
