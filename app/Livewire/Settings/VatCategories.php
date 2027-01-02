<?php

namespace App\Livewire\Settings;

// spec: 024-vat-and-tax-mode (K3)

use App\Domain\Vat\VatCategoryService;
use App\Models\VatCategory;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class VatCategories extends Component
{
    public bool $adding = false;

    public string $name = '';

    public bool $isExempt = false;

    /** Category whose rate dialog is open. */
    public ?int $rateFor = null;

    public string $rate = '';

    public string $effectiveFrom = '';

    public function mount(): void
    {
        $this->authorize('settings.vat');
    }

    public function openAdd(): void
    {
        $this->closeDialog();
        $this->adding = true;
    }

    public function openRate(int $id): void
    {
        $this->closeDialog();
        $this->rateFor = $id;
        $this->effectiveFrom = now()->toDateString();
    }

    public function closeDialog(): void
    {
        $this->reset('adding', 'name', 'isExempt', 'rateFor', 'rate', 'effectiveFrom');
        $this->resetErrorBag();
    }

    public function create(VatCategoryService $svc): void
    {
        $this->resetErrorBag();
        $svc->create($this->name, $this->isExempt, auth()->user());
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __('vat.toast.category_added'));
    }

    public function addRate(VatCategoryService $svc): void
    {
        $this->resetErrorBag();
        $rate = strtr(trim($this->rate), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
        try {
            $svc->addRate(VatCategory::findOrFail($this->rateFor), $rate, $this->effectiveFrom, auth()->user());
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError($key === 'effective_from' ? 'effectiveFrom' : $key, $messages[0]);
            }

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __('vat.toast.rate_added'));
    }

    public function setActive(int $id, bool $active, VatCategoryService $svc): void
    {
        $svc->setActive(VatCategory::findOrFail($id), $active, auth()->user());
        $this->dispatch('toast', type: 'ok', message: __('vat.toast.saved'));
    }

    public function render(VatCategoryService $svc): View
    {
        $categories = $svc->list(auth()->user());

        return view('livewire.settings.vat-categories', [
            'categories' => $categories,
            'rateCategory' => $this->rateFor ? $categories->firstWhere('id', $this->rateFor) : null,
            'isPast' => $this->effectiveFrom !== '' && $this->effectiveFrom < now()->toDateString(),
            'earliest' => now()->subDays(VatCategoryService::MAX_PAST_DAYS)->toDateString(),
        ])->extends('layouts.app')->layoutData(['title' => __('vat.categories.title')]);
    }
}
