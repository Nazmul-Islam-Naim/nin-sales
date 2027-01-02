<?php

namespace App\Livewire\Purchases;

// contract: 010-purchase-and-supplier-payment v1

use App\Domain\Purchases\PurchaseRuleException;
use App\Domain\Purchases\PurchaseService;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\Supplier;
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
    public int $purchaseId = 0;

    public bool $voidOpen = false;

    public string $voidReason = '';

    public string $dialogError = '';

    /** Route value: model, purchase number (PUR-000001) or id. */
    public function mount(mixed $purchase = null): void
    {
        $this->authorize('purchase.view');
        $this->purchaseId = match (true) {
            is_object($purchase) => (int) $purchase->getKey(),
            is_string($purchase) && str_starts_with($purchase, 'PUR-') => (int) Purchase::where('purchase_no', $purchase)->firstOrFail()->id,
            default => (int) $purchase,
        };
        app(PurchaseService::class)->find($this->purchaseId); // 404 for an unknown purchase
    }

    public function openVoid(): void
    {
        $this->authorize('purchase.void');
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

    public function confirmVoid(PurchaseService $svc): void
    {
        $this->authorize('purchase.void');
        $this->dialogError = '';
        if (trim($this->voidReason) === '') {
            $this->dialogError = __('purchases.errors.reason_required');

            return;
        }
        try {
            $svc->void($svc->find($this->purchaseId), trim($this->voidReason), auth()->user());
        } catch (PurchaseRuleException $e) {
            $this->dialogError = $this->ruleText($e); // incl. stock_short with the product names

            return;
        } catch (ValidationException $e) {
            $this->dialogError = (string) collect($e->errors())->flatten()->first();

            return;
        } catch (AuthorizationException) {
            $this->dialogError = __('purchases.errors.forbidden');

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __('purchases.toast.voided'));
    }

    public function render(PurchaseService $svc): View
    {
        $this->authorize('purchase.view');
        $p = $svc->find($this->purchaseId);
        $u = auth()->user();
        $units = ProductUnit::whereIn('id', $p->items->pluck('product_unit_id'))->get()->keyBy('id');
        $products = Product::withTrashed()->select(Product::PUBLIC_COLUMNS)->whereIn('id', $units->pluck('product_id'))->get()->keyBy('id');
        $userIds = array_filter([$p->created_by, $p->voided_by]);

        return view('livewire.purchases.show', [
            'p' => $p,
            'units' => $units,
            'products' => $products,
            'supplier' => $p->supplier ?? Supplier::find($p->supplier_id),
            'users' => User::whereIn('id', $userIds)->pluck('name', 'id'),
            'showCost' => $u->can('purchase.create') || $u->can('product.view_cost'),
            'canVoid' => $u->can('purchase.void') && $p->status !== 'void',
            'canReturn' => $u->can('supplier_return.create') && $p->status !== 'void',
            'saved' => (bool) session('purchase_saved'),
        ])->extends('layouts.app')->layoutData(['title' => __('purchases.title.show')]);
    }
}
