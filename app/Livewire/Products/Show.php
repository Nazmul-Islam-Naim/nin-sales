<?php

namespace App\Livewire\Products;

// contract: 006-product-master v1

use App\Domain\Products\ProductRuleException;
use App\Domain\Products\ProductService;
use Illuminate\View\View;
use Livewire\Component;

class Show extends Component
{
    public int $productId = 0;

    /** '' | deactivate | delete */
    public string $dialog = '';

    public string $dialogError = '';

    public function mount(mixed $product = null): void
    {
        $this->authorize('product.view');
        $this->productId = (int) (is_object($product) ? $product->getKey() : $product);
        app(ProductService::class)->find($this->productId, auth()->user()); // 404 for an unknown id
    }

    public function open(string $dialog): void
    {
        $this->authorize('product.update');
        abort_unless(in_array($dialog, ['deactivate', 'delete'], true), 422);
        $this->dialog = $dialog;
        $this->dialogError = '';
    }

    public function closeDialog(): void
    {
        $this->dialog = '';
        $this->dialogError = '';
    }

    public function setActive(bool $active, ProductService $products): void
    {
        $this->authorize('product.update');
        $user = auth()->user();
        try {
            $products->setActive($products->find($this->productId, $user), $active, $user);
        } catch (ProductRuleException $e) {
            $this->dialogError = __($e->getMessage());

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __($active ? 'products.reactivated' : 'products.deactivated'));
    }

    public function delete(ProductService $products): mixed
    {
        $this->authorize('product.update');
        $user = auth()->user();
        try {
            $products->delete($products->find($this->productId, $user), $user);
        } catch (ProductRuleException $e) {
            $this->dialogError = __($e->getMessage());

            return null;
        }

        return $this->redirect('/products');
    }

    public function render(ProductService $products): View
    {
        $this->authorize('product.view');
        $user = auth()->user();
        $p = $products->find($this->productId, $user);

        return view('livewire.products.show', [
            'p' => $p,
            'units' => $p->units->sortByDesc('is_base')->values(),
            'history' => $products->priceHistory($p)->loadMissing('user'),
            'showCost' => $user->can('product.view_cost'),
            'cost' => $user->can('product.view_cost') ? $products->costFor($p, $user) : null,
            'canUpdate' => $user->can('product.update'),
        ])->extends('layouts.app')->layoutData(['title' => __('products.detail_title')]);
    }
}
