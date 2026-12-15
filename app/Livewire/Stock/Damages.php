<?php

namespace App\Livewire\Stock;

// contract: 011-stock v1

use App\Domain\Stock\DamageService;
use App\Domain\Stock\InsufficientStock;
use App\Domain\Stock\StockRuleException;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockLot;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Damages extends Component
{
    use UiHelpers;
    use WithPagination;

    public const REASONS = ['broken', 'expired', 'lost', 'other'];

    public bool $formOpen = false;

    public string $lotId = '';

    public string $quantity = '';

    public string $reasonCode = '';

    public string $note = '';

    public string $date = '';

    #[Url(except: '')]
    public string $fReason = '';

    #[Url(except: '')]
    public string $dateFrom = '';

    #[Url(except: '')]
    public string $dateTo = '';

    public function mount(): void
    {
        $this->authorize('damage.create');
        $this->date = now()->toDateString();
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['fReason', 'dateFrom', 'dateTo'], true)) {
            $this->resetPage();
        }
    }

    protected function afterPick(): void
    {
        $this->lotId = '';
    }

    public function toggleForm(): void
    {
        $this->authorize('damage.create');
        $this->formOpen = ! $this->formOpen;
        $this->resetErrorBag();
    }

    public function save(DamageService $svc): void
    {
        $this->authorize('damage.create');
        $this->resetErrorBag();
        $q = $this->num($this->quantity);
        $bad = false;
        if (! ctype_digit($this->productId)) {
            $this->addError('productId', __('stock.errors.product_required'));
            $bad = true;
        }
        if (! $this->isQty($q) || bccomp($q, '0', 3) <= 0) {
            $this->addError('quantity', __('stock.errors.quantity_positive'));
            $bad = true;
        }
        if (! in_array($this->reasonCode, self::REASONS, true)) {
            $this->addError('reasonCode', __('stock.errors.reason_required'));
            $bad = true;
        }
        if ($bad) {
            $this->addError('form', __('stock.errors.save_failed'));

            return;
        }
        try {
            $svc->create((int) $this->productId, ctype_digit($this->lotId) ? (int) $this->lotId : null, $q, $this->reasonCode, trim($this->note) ?: null, $this->date, auth()->user());
        } catch (ValidationException $e) {
            $this->addServiceErrors($e, ['product_id' => 'productId', 'quantity' => 'quantity', 'reason' => 'reasonCode', 'lot_id' => 'lotId']);
            $this->addError('form', __('stock.errors.save_failed'));

            return;
        } catch (AuthorizationException) {
            $this->addError('form', __('stock.errors.no_permission'));

            return;
        } catch (StockRuleException|InsufficientStock $e) {
            $this->addError('form', $this->ruleText($e));

            return;
        }
        $this->clearProduct();
        $this->reset('quantity', 'reasonCode', 'note', 'formOpen');
        $this->dispatch('toast', type: 'ok', message: __('stock.toast.damage_saved'));
    }

    public function render(DamageService $svc): View
    {
        $this->authorize('damage.create');
        $user = auth()->user();
        $page = $svc->search([
            'reason' => in_array($this->fReason, self::REASONS, true) ? $this->fReason : null,
            'from' => $this->dateFrom ?: null,
            'to' => $this->dateTo ?: null,
        ], 25);
        $list = $page->getCollection();
        // Lots are read straight from the model: the writer's lotsFor() needs a transaction.
        $lots = ctype_digit($this->productId)
            ? StockLot::query()->where('product_id', (int) $this->productId)->where('quantity', '>', 0)->orderByRaw('expiry_date is null')->orderBy('expiry_date')->orderBy('id')->get()
            : collect();
        $base = ctype_digit($this->productId) ? ProductUnit::query()->where('product_id', (int) $this->productId)->where('is_base', true)->value('unit_name') : null;
        $lot = $lots->firstWhere('id', (int) $this->lotId);

        return view('livewire.stock.damages', [
            'page' => $page,
            'products' => Product::query()->whereIn('id', $list->pluck('product_id')->unique())->get(['id', 'sku', 'name_bn', 'name_en'])->keyBy('id'),
            'lotsById' => StockLot::query()->whereIn('id', $list->pluck('stock_lot_id')->filter()->unique())->get(['id', 'expiry_date'])->keyBy('id'),
            'showCost' => $user->can('product.view_cost'),
            'lots' => $lots,
            'baseUnit' => $base,
            'preview' => $lot && $user->can('product.view_cost') && $this->isQty($this->num($this->quantity)) ? bcmul($this->num($this->quantity), (string) $lot->unit_cost, 4) : null,
            'suggest' => $this->productResults(),
            'filtered' => $this->fReason !== '' || $this->dateFrom !== '' || $this->dateTo !== '',
        ])->extends('layouts.app')->layoutData(['title' => __('stock.title.damages')]);
    }
}
