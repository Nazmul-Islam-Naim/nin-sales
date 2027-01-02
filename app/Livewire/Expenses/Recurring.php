<?php

namespace App\Livewire\Expenses;

// spec: 020-recurring-expense

use App\Domain\Accounts\AccountService;
use App\Domain\Expenses\ExpenseCategoryService;
use App\Domain\Expenses\ExpenseRuleException;
use App\Domain\Expenses\RecurringExpenseData;
use App\Domain\Expenses\RecurringExpenseQuery;
use App\Domain\Expenses\RecurringExpenseService;
use App\Models\Expense;
use App\Models\RecurringExpense;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

class Recurring extends Component
{
    use UiHelpers, WithFileUploads;

    /** '' | active | inactive */
    #[Url(except: '')]
    public string $state = '';

    /** '' | edit | pay */
    #[Locked]
    public string $dialog = '';

    /** 0 while adding */
    #[Locked]
    public int $itemId = 0;

    public string $title = '';

    public string $categoryId = '';

    public string $accountId = '';

    public string $amount = '';

    public string $day = '';

    public string $date = '';

    public string $note = '';

    public $receipt = null;

    /** Number of the expense just created, for the link. */
    #[Locked]
    public string $paidNo = '';

    public function mount(): void
    {
        $this->authorize('expense.view');
    }

    public function openEdit(int $id = 0): void
    {
        $this->authorize('expense.manage');
        $this->closeDialog();
        $item = $id ? RecurringExpense::findOrFail($id) : null;
        $this->fillFrom($item);
        $this->accountId = (string) ($item->account_id ?? app(AccountService::class)->picker()->first()?->id);
        $this->day = (string) $item?->day_of_month;
        [$this->dialog, $this->itemId] = ['edit', $id];
    }

    public function openPay(int $id): void
    {
        $this->authorize('expense.create');
        $this->closeDialog();
        $this->fillFrom(RecurringExpense::where('is_active', true)->findOrFail($id));
        $this->date = today()->toDateString();
        [$this->dialog, $this->itemId, $this->paidNo] = ['pay', $id, ''];
    }

    private function fillFrom(?RecurringExpense $item): void
    {
        $this->title = (string) $item?->title;
        $this->categoryId = (string) $item?->expense_category_id;
        $this->accountId = (string) $item?->account_id;
        $this->amount = (string) $item?->amount;
    }

    public function closeDialog(): void
    {
        $this->reset('dialog', 'itemId', 'title', 'categoryId', 'accountId', 'amount', 'day', 'date', 'note', 'receipt');
        $this->resetErrorBag();
    }

    /** A corrected field must not keep showing the error from the last save. */
    public function updated(string $name): void
    {
        if ($name !== 'receipt') {
            $this->resetErrorBag($name);
        }
    }

    public function updatedReceipt(): void
    {
        $this->authorize('expense.create');
        $this->resetErrorBag('receipt');
        try {
            $this->validateOnly('receipt', ['receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:2048']], attributes: ['receipt' => __('expenses.fields.receipt')]);
        } catch (ValidationException $e) {
            $this->receipt = null;
            throw $e;
        }
    }

    public function save(RecurringExpenseService $svc): void
    {
        $this->authorize('expense.manage');
        if ($this->dialog !== 'edit') { // double click after success
            return;
        }
        $day = $this->num($this->day);
        $data = new RecurringExpenseData($this->title, (int) $this->categoryId, (int) $this->accountId, $this->num($this->amount), ctype_digit($day) ? (int) $day : 0);
        $this->attempt(function () use ($svc, $data) {
            $this->itemId ? $svc->update(RecurringExpense::findOrFail($this->itemId), $data, auth()->user()) : $svc->create($data, auth()->user());
            $this->closeDialog();
            $this->dispatch('toast', type: 'ok', message: __('recurring.toast.saved'));
        });
    }

    public function pay(RecurringExpenseService $svc): void
    {
        $this->authorize('expense.create');
        if ($this->dialog !== 'pay') { // double click after success
            return;
        }
        $this->attempt(function () use ($svc) {
            $result = $svc->pay(RecurringExpense::findOrFail($this->itemId), auth()->user(), $this->num($this->amount), $this->date, (int) $this->accountId, $this->receipt, trim($this->note) ?: null);
            $this->closeDialog();
            $this->paidNo = $result->expense->expense_no;
            $this->dispatch('toast', type: 'ok', message: __('expenses.toast.created', ['no' => $this->paidNo]));
        });
    }

    public function setActive(int $id, bool $active, RecurringExpenseService $svc): void
    {
        $this->authorize('expense.manage');
        $item = RecurringExpense::findOrFail($id);
        $active ? $svc->reactivate($item, auth()->user()) : $svc->deactivate($item, auth()->user());
        $this->dispatch('toast', type: 'ok', message: __($active ? 'recurring.toast.reactivated' : 'recurring.toast.deactivated'));
    }

    private function attempt(callable $work): void
    {
        $this->resetErrorBag();
        try {
            $work();
        } catch (ValidationException $e) {
            $this->addExpenseErrors($e, $this->dialog === 'pay' ? ['categoryId' => 'form'] : []); // the pay dialog has no category field
        } catch (ExpenseRuleException $e) {
            $this->addError('form', $this->ruleText($e));
        }
    }

    public function render(RecurringExpenseService $svc, RecurringExpenseQuery $query, ExpenseCategoryService $categories, AccountService $accounts): View
    {
        $this->authorize('expense.view');
        $u = auth()->user();
        $items = $svc->list($u, match ($this->state) {
            'active' => true, 'inactive' => false, default => null
        });

        return view('livewire.expenses.recurring', [
            'items' => $items,
            'due' => $query->due(today()),
            'paidOn' => Expense::whereIn('recurring_expense_id', $items->modelKeys())->where('status', 'active')
                ->whereDate('expense_date', '>=', today()->startOfMonth()->toDateString())->whereDate('expense_date', '<=', today()->endOfMonth()->toDateString())
                ->pluck('expense_date', 'recurring_expense_id'),
            'item' => $this->itemId ? RecurringExpense::with('category')->find($this->itemId) : null,
            'categories' => $this->dialog === 'edit' ? $categories->active() : collect(),
            'accounts' => $this->dialog !== '' ? $accounts->picker()->pluck('name', 'id') : collect(),
            'canManage' => $u->can('expense.manage'),
            'canPay' => $u->can('expense.create'),
        ])->extends('layouts.app')->layoutData(['title' => __('recurring.title.index')]);
    }
}
