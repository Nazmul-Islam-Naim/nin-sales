<?php

namespace App\Livewire\Expenses;

// contract: 017-expense v2

use App\Domain\Expenses\ExpenseCategoryService;
use App\Domain\Expenses\ExpenseRuleException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Categories extends Component
{
    use UiHelpers;

    private const MAP = ['name_en' => 'nameEn', 'name_bn' => 'nameBn'];

    /** null = dialog closed, 0 = adding, >0 = renaming that category */
    #[Locked]
    public ?int $editId = null;

    public string $nameEn = '';

    public string $nameBn = '';

    public function mount(): void
    {
        $this->authorize('expense.manage');
    }

    public function open(int $id = 0): void
    {
        $this->authorize('expense.manage');
        $category = $id ? app(ExpenseCategoryService::class)->all()->firstWhere('id', $id) : null;
        abort_if($id !== 0 && $category === null, 404);
        $this->editId = $id;
        $this->nameEn = (string) $category?->name_en;
        $this->nameBn = (string) $category?->name_bn;
        $this->resetErrorBag();
    }

    public function closeDialog(): void
    {
        $this->reset('editId', 'nameEn', 'nameBn');
        $this->resetErrorBag();
    }

    public function save(ExpenseCategoryService $svc): void
    {
        $this->authorize('expense.manage');
        if ($this->editId === null) {
            return;
        }
        $this->resetErrorBag();
        $data = ['name_en' => trim($this->nameEn), 'name_bn' => trim($this->nameBn) ?: null];
        try {
            if ($this->editId === 0) {
                $svc->create($data, auth()->user());
            } else {
                $svc->update($svc->all()->firstWhere('id', $this->editId) ?? abort(404), $data, auth()->user());
            }
        } catch (ValidationException $e) {
            $this->addExpenseErrors($e, self::MAP);

            return;
        } catch (ExpenseRuleException $e) {
            $this->addError('form', $this->ruleText($e));

            return;
        } catch (AuthorizationException) {
            $this->addError('form', __('expenses.errors.forbidden'));

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __('expenses.toast.category_saved'));
    }

    public function setActive(int $id, bool $active, ExpenseCategoryService $svc): void
    {
        $this->authorize('expense.manage');
        $category = $svc->all()->firstWhere('id', $id) ?? abort(404);
        try {
            $active ? $svc->reactivate($category, auth()->user()) : $svc->deactivate($category, auth()->user());
        } catch (ExpenseRuleException $e) {
            $this->dispatch('toast', type: 'bad', message: $this->ruleText($e));

            return;
        }
        $this->dispatch('toast', type: 'ok', message: __($active ? 'expenses.toast.category_reactivated' : 'expenses.toast.category_deactivated'));
    }

    public function render(ExpenseCategoryService $svc): View
    {
        $this->authorize('expense.manage');

        return view('livewire.expenses.categories', [
            'categories' => $svc->all(),
        ])->extends('layouts.app')->layoutData(['title' => __('expenses.title.categories')]);
    }
}
