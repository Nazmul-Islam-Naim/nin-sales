<?php

namespace App\Livewire\Inbox;

// spec: 030-inbox-and-quotation

use App\Domain\Quotations\QuotationRuleException;
use App\Domain\Retailers\RetailerService;
use App\Domain\Shop\RequestInbox;
use App\Models\WebsiteRequest;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public int $requestId = 0;

    public string $status = '';

    public string $staffNote = '';

    public bool $picking = false;

    public string $retailerSearch = '';

    public function mount(int $request, RequestInbox $inbox): void
    {
        $r = $inbox->find($request, auth()->user());
        $this->requestId = $r->id;
        $this->status = $r->status;
        $this->staffNote = (string) $r->staff_note;
    }

    public function save(RequestInbox $inbox): void
    {
        $this->resetErrorBag();
        $r = $inbox->find($this->requestId, auth()->user());
        try {
            $inbox->update($r, $this->status, $this->staffNote, auth()->user());
        } catch (QuotationRuleException $e) {
            $this->status = $r->status;
            $this->addError('status', __($e->getMessage()));

            return;
        }
        $this->dispatch('toast', type: 'ok', message: __('inbox.saved'));
    }

    public function pickRetailer(int $id, RequestInbox $inbox): void
    {
        $inbox->linkRetailer($inbox->find($this->requestId, auth()->user()), $id, auth()->user());
        $this->picking = false;
        $this->retailerSearch = '';
    }

    public function render(RequestInbox $inbox, RetailerService $retailers): View
    {
        $user = auth()->user();
        $r = $inbox->find($this->requestId, $user);

        return view('livewire.inbox.show', [
            'r' => $r,
            'retailer' => $inbox->retailerFor($r),
            'found' => $this->picking && trim($this->retailerSearch) !== '' ? $retailers->picker(trim($this->retailerSearch), 8) : collect(),
            'statuses' => WebsiteRequest::STATUSES,
            'canOrder' => $r->canBeUsed() && $user->can('invoice.create'),
            'canQuote' => $r->canBeUsed() && $user->can('quotation.create'),
            'canAddRetailer' => $user->can('retailer.update'),
            'canQuotations' => $user->can('quotation.view'),
            'canInvoice' => $user->can('invoice.view'),
        ])->extends('layouts.app')->layoutData(['title' => $r->reference]);
    }
}
