<?php

namespace App\Livewire\Deliveries;

// spec: 019-delivery-and-trips

use App\Domain\Deliveries\DeliveryAccess;
use App\Domain\Deliveries\DeliveryData;
use App\Domain\Deliveries\DeliveryService;
use App\Models\Delivery;
use App\Models\Invoice;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** New delivery for one invoice (arrives from the invoice page, or by typing the number). */
class Form extends Component
{
    use UiHelpers;

    #[Locked]
    public int $invoiceId = 0;

    public string $invoiceNo = '';

    public string $method = 'own';

    public string $courierName = '';

    public string $trackingNo = '';

    public string $courierFee = '';

    public string $note = '';

    public function mount(DeliveryAccess $access): void
    {
        $this->authorize('delivery.update');
        $access->assertOffice(auth()->user());
        $id = request()->query('invoice');
        if (is_scalar($id) && ctype_digit((string) $id)) {
            $this->pick(Invoice::find((int) $id));
        }
    }

    public function findInvoice(DeliveryAccess $access): void
    {
        $this->authorize('delivery.update');
        $access->assertOffice(auth()->user());
        $this->resetErrorBag();
        $this->pick(Invoice::where('invoice_no', strtoupper(trim($this->invoiceNo)))->first());
    }

    private function pick(?Invoice $invoice): void
    {
        $error = match (true) {
            ! $invoice => 'invoice_not_found',
            $invoice->status === 'void' => 'invoice_void',
            Delivery::where('invoice_id', $invoice->id)->exists() => 'already_exists',
            default => null,
        };
        if ($error) {
            $this->addError('invoiceNo', __('deliveries.errors.'.$error));

            return;
        }
        $this->invoiceId = $invoice->id;
        $this->invoiceNo = $invoice->invoice_no;
    }

    public function updated(string $name): void
    {
        $this->resetErrorBag([$name, 'form']);
    }

    public function save(DeliveryService $svc): void
    {
        $this->authorize('delivery.update');
        if ($this->invoiceId === 0) {
            return;
        }
        $delivery = null;
        $data = new DeliveryData($this->method, $this->courierName, $this->trackingNo, $this->num($this->courierFee), $this->note);
        if ($this->attempt(function () use ($svc, $data, &$delivery) {
            $delivery = $svc->create($this->invoiceId, $data, auth()->user());
        })) {
            session()->flash('delivery_saved', true);
            $this->redirectRoute('deliveries.show', $delivery->id);
        }
    }

    public function render(): View
    {
        $this->authorize('delivery.update');

        return view('livewire.deliveries.form', [
            'invoice' => $this->invoiceId ? Invoice::with('retailer.area')->findOrFail($this->invoiceId) : null,
        ])->extends('layouts.app')->layoutData(['title' => __('deliveries.title.create')]);
    }
}
