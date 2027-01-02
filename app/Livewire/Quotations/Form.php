<?php

namespace App\Livewire\Quotations;

// spec: 030-inbox-and-quotation

use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Quotations\QuotationService;
use App\Livewire\Invoices\Form as OrderForm;

/** The order form without payment, plus a valid-until date. */
class Form extends OrderForm
{
    public string $validUntil = '';

    protected function ability(): string
    {
        return 'quotation.create';
    }

    protected function home(): string
    {
        return '/quotations';
    }

    protected function viewName(): string
    {
        return 'livewire.quotations.form';
    }

    protected function pageTitle(): string
    {
        return __('quotations.create');
    }

    public function mount(): void
    {
        $this->validUntil = now()->addDays(QuotationService::VALID_DAYS)->toDateString();
        parent::mount();
    }

    protected function fillFromSource(): void
    {
        if ($id = $this->queryId('from')) { // copy of an older quotation; the old one is left as it is
            $q = app(QuotationService::class)->find($id, auth()->user());
            $this->requestId = $q->request?->canBeUsed() ? $q->website_request_id : null;
            $this->sourceLabel = __('quotations.copy_of', ['no' => $q->quotation_no]);
            $this->fillFromQuotation($q);
        } elseif ($this->queryId('quotation') === null) {
            parent::fillFromSource();
        }
    }

    protected function store(InvoiceData $data, InvoiceService $svc): string
    {
        $q = app(QuotationService::class)->create($data, $this->validUntil, $this->requestId, auth()->user());
        session()->flash('quotation_saved', true);

        return '/quotations/'.$q->id;
    }
}
