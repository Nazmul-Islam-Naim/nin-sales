<?php

namespace App\Livewire\Invoices;

// contract: 012-order-and-invoice v1

use App\Domain\Invoices\InvoiceRuleException;
use App\Domain\Invoices\InvoiceService;
use App\Models\Delivery;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockLot;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    use UiHelpers;

    #[Locked]
    public int $invoiceId = 0;

    public bool $voidOpen = false;

    public string $voidReason = '';

    public string $dialogError = '';

    /** Route value: model, invoice number (INV-000001) or id. */
    public function mount(mixed $invoice = null): void
    {
        $this->authorize('invoice.view');
        $svc = app(InvoiceService::class);
        $this->invoiceId = match (true) {
            is_object($invoice) => (int) $invoice->getKey(),
            is_string($invoice) && str_starts_with($invoice, 'INV-') => (int) $svc->findByNo($invoice, auth()->user())->id,
            default => (int) $invoice,
        };
        $svc->find($this->invoiceId, auth()->user()); // 404 for an unknown invoice
    }

    public function openVoid(): void
    {
        $this->authorize('invoice.void');
        $this->voidOpen = true;
        $this->voidReason = '';
        $this->dialogError = '';
    }

    public function closeDialog(): void
    {
        $this->voidOpen = false;
        $this->voidReason = '';
        $this->dialogError = '';
    }

    public function confirmVoid(InvoiceService $svc): void
    {
        $this->authorize('invoice.void');
        $this->dialogError = '';
        if (trim($this->voidReason) === '') {
            $this->dialogError = __('invoices.errors.reason_required');

            return;
        }
        try {
            $svc->void($svc->find($this->invoiceId, auth()->user()), trim($this->voidReason), auth()->user());
        } catch (InvoiceRuleException $e) {
            $this->dialogError = $this->ruleText($e);

            return;
        } catch (ValidationException $e) {
            $this->dialogError = $this->ruleText(new \RuntimeException((string) collect($e->errors())->flatten()->first()));

            return;
        } catch (AuthorizationException) {
            $this->dialogError = __('invoices.errors.forbidden');

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __('invoices.toast.voided'));
    }

    public function render(InvoiceService $svc): View
    {
        $this->authorize('invoice.view');
        $u = auth()->user();
        $inv = $svc->find($this->invoiceId, $u); // cost fields are stripped by the service unless product.view_cost
        $showCost = $u->can('product.view_cost');
        $units = ProductUnit::whereIn('id', $inv->items->pluck('product_unit_id'))->get()->keyBy('id');
        $products = Product::withTrashed()->select(Product::PUBLIC_COLUMNS)->whereIn('id', $units->pluck('product_id'))->get()->keyBy('id');
        $lots = StockLot::whereIn('id', $inv->items->pluck('stock_lot_id')->filter())->get()->keyBy('id');

        $cost = null;
        if ($showCost) { // computed only for users who may see it
            $cost = ['lines' => [], 'total' => '0.0000'];
            foreach ($inv->items as $it) {
                $c = bcmul((string) $it->cost_at_sale, (string) $it->base_qty, 4);
                $cost['lines'][$it->id] = $c;
                $cost['total'] = bcadd($cost['total'], $c, 4);
            }
        }

        return view('livewire.invoices.show', [
            'inv' => $inv,
            'units' => $units,
            'products' => $products,
            'lots' => $lots,
            'retailer' => $inv->retailer,
            'users' => User::whereIn('id', array_filter([$inv->created_by, $inv->voided_by]))->pluck('name', 'id'),
            'showCost' => $showCost,
            'cost' => $cost,
            'canVoid' => $u->can('invoice.void') && $inv->status !== 'void',
            'delivery' => Delivery::where('invoice_id', $inv->id)->first(['id', 'status']),
            'canOpenDelivery' => $u->can('delivery.view'),
            'canDeliver' => $u->can('delivery.update') && $inv->status !== 'void',
            'saved' => (bool) session('invoice_saved'),
        ])->extends('layouts.app')->layoutData(['title' => __('invoices.title.show')]);
    }
}
