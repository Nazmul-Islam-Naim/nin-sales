<?php

namespace App\Livewire\Stock;

// contract: 011-stock v1

use App\Domain\Stock\InsufficientStock;
use App\Domain\Stock\StockCountService;
use App\Domain\Stock\StockRuleException;
use App\Models\Product;
use App\Models\StockCount;
use App\Support\Numeric;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class Counts extends Component
{
    use UiHelpers;

    #[Url(except: '')]
    public string $date = '';

    public string $countedQty = '';

    public string $reason = '';

    /** '' | one | all */
    public string $dialog = '';

    public int $dialogRow = 0;

    public string $dialogError = '';

    public function mount(StockCountService $svc): void
    {
        $this->authorize('stock.adjust');
        $this->date = $this->validDate($this->date) ? $this->date : now()->toDateString();
        $svc->startSession($this->date);
    }

    private function validDate(string $d): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4));
    }

    public function updatedDate(StockCountService $svc): void
    {
        $this->authorize('stock.adjust');
        $this->closeDialog();
        if (! $this->validDate($this->date)) {
            $this->date = now()->toDateString();
            $this->addError('date', __('stock.errors.date_invalid'));
        }
        $svc->startSession($this->date);
    }

    public function addRow(StockCountService $svc): void
    {
        $this->authorize('stock.adjust');
        $this->resetErrorBag();
        $q = $this->num($this->countedQty);
        $bad = false;
        if (! ctype_digit($this->productId)) {
            $this->addError('productId', __('stock.errors.product_required'));
            $bad = true;
        }
        if ($q === '' || ! $this->isQty($q)) {
            $this->addError('countedQty', __('stock.errors.counted_invalid'));
            $bad = true;
        }
        if ($bad) {
            return;
        }
        try {
            $svc->addRow((int) $this->productId, $q, trim($this->reason) ?: null, $this->date, auth()->user());
        } catch (ValidationException $e) {
            $this->addServiceErrors($e, ['product_id' => 'productId', 'counted_qty' => 'countedQty', 'reason' => 'reason']);

            return;
        } catch (AuthorizationException) {
            $this->addError('form', __('stock.errors.no_permission'));

            return;
        } catch (StockRuleException $e) {
            $this->addError('form', $this->ruleText($e));

            return;
        }
        $this->clearProduct();
        $this->countedQty = '';
        $this->reason = '';
        $this->dispatch('toast', type: 'ok', message: __('stock.toast.row_added'));
    }

    public function open(string $dialog, int $row = 0): void
    {
        $this->authorize('stock.adjust');
        abort_unless(in_array($dialog, ['one', 'all'], true), 422);
        $this->dialog = $dialog;
        $this->dialogRow = $row;
        $this->dialogError = '';
    }

    public function closeDialog(): void
    {
        $this->dialog = '';
        $this->dialogRow = 0;
        $this->dialogError = '';
    }

    public function confirm(StockCountService $svc): void
    {
        $this->authorize('stock.adjust');
        $user = auth()->user();
        try {
            if ($this->dialog === 'one') {
                $svc->adjust(StockCount::query()->where('count_date', $this->date)->findOrFail($this->dialogRow), $user);
                $msg = __('stock.toast.adjusted');
            } elseif ($this->dialog === 'all') {
                $msg = __('stock.toast.adjusted_all', ['count' => Numeric::format($svc->adjustAll($this->date, $user))]);
            } else {
                return;
            }
        } catch (AuthorizationException) {
            $this->dialogError = __('stock.errors.no_permission');

            return;
        } catch (StockRuleException|InsufficientStock $e) {
            $this->dialogError = $this->ruleText($e);

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: $msg);
    }

    public function render(StockCountService $svc): View
    {
        $this->authorize('stock.adjust');
        $rows = $svc->rows($this->date);

        return view('livewire.stock.counts', [
            'rows' => $rows,
            'pending' => $rows->filter(fn ($r) => ! $r->adjusted && bccomp((string) $r->difference, '0', 3) !== 0)->values(),
            'products' => Product::query()->whereIn('id', $rows->pluck('product_id')->unique())->get(['id', 'sku', 'name_bn', 'name_en'])->keyBy('id'),
            'suggest' => $this->productResults(),
        ])->extends('layouts.app')->layoutData(['title' => __('stock.title.counts')]);
    }
}
