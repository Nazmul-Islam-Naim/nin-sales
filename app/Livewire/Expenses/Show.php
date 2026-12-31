<?php

namespace App\Livewire\Expenses;

// contract: 017-expense v2

use App\Domain\Expenses\ExpenseRuleException;
use App\Domain\Expenses\ExpenseService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    use UiHelpers;

    #[Locked]
    public int $expenseId = 0;

    public bool $voidOpen = false;

    public string $reason = '';

    public string $dialogError = '';

    public function mount(mixed $expense = null): void
    {
        $this->authorize('expense.view');
        $idOrNo = is_object($expense) ? $expense->getKey() : $expense;
        $this->expenseId = (int) app(ExpenseService::class)->find($idOrNo, auth()->user())->id; // 404 for an unknown one
    }

    public function openVoid(): void
    {
        $this->authorize('expense.void');
        $this->voidOpen = true;
        $this->reason = '';
        $this->dialogError = '';
    }

    public function closeDialog(): void
    {
        $this->voidOpen = false;
        $this->reason = '';
        $this->dialogError = '';
    }

    public function confirmVoid(ExpenseService $svc): void
    {
        $this->authorize('expense.void');
        $this->dialogError = '';
        $reason = trim($this->reason);
        if ($reason === '') {
            $this->dialogError = __('expenses.errors.reason_required');

            return;
        }
        if (mb_strlen($reason) > 255) {
            $this->dialogError = __('expenses.errors.reason_too_long');

            return;
        }
        try {
            $svc->void($svc->find($this->expenseId, auth()->user()), $reason, auth()->user());
        } catch (ExpenseRuleException $e) {
            $this->dialogError = $this->ruleText($e);

            return;
        } catch (ValidationException $e) {
            $this->dialogError = __((string) collect($e->errors())->flatten()->first());

            return;
        } catch (AuthorizationException) {
            $this->dialogError = __('expenses.errors.forbidden');

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __('expenses.toast.voided'));
    }

    public function render(ExpenseService $svc): View
    {
        $this->authorize('expense.view');
        $u = auth()->user();

        return view('livewire.expenses.show', [
            'e' => $svc->find($this->expenseId, $u),
            'canVoid' => $u->can('expense.void'),
            'canCreate' => $u->can('expense.create'),
        ])->extends('layouts.app')->layoutData(['title' => __('expenses.title.show')]);
    }
}
