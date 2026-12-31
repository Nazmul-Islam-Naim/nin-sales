<?php

namespace App\Livewire\Expenses;

// contract: 017-expense v2

use App\Domain\Accounts\AccountService;
use App\Domain\Expenses\ExpenseCategoryService;
use App\Domain\Expenses\ExpenseData;
use App\Domain\Expenses\ExpenseRuleException;
use App\Domain\Expenses\ExpenseService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;

class Form extends Component
{
    use UiHelpers, WithFileUploads;

    public string $categoryId = '';

    public string $categorySearch = '';

    public string $accountId = '';

    public string $amount = '';

    public string $date = '';

    public string $note = '';

    public $receipt = null;

    /** Idempotency token: same value on every retry of this form, renewed by "add another". */
    public string $token = '';

    /** Expense number after a successful save (shows the done panel). */
    public string $savedNo = '';

    public bool $savedLowBalance = false;

    public bool $savedOldDate = false;

    public function mount(): void
    {
        $this->authorize('expense.create');
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset('categoryId', 'categorySearch', 'amount', 'note', 'receipt', 'savedNo', 'savedLowBalance', 'savedOldDate');
        $this->accountId = (string) (app(AccountService::class)->picker()->first()->id ?? '');
        $this->date = now()->toDateString();
        $this->token = (string) Str::uuid();
        $this->resetErrorBag();
    }

    /** A corrected field must not keep showing the error from the last save. */
    public function updated(string $name): void
    {
        if ($name !== 'receipt') { // updatedReceipt() owns the receipt error
            $this->resetErrorBag($name);
        }
    }

    public function addAnother(): void
    {
        $this->authorize('expense.create');
        $this->resetForm();
    }

    public function updatedReceipt(): void
    {
        $this->authorize('expense.create');
        $this->resetErrorBag('receipt');
        try {
            $this->validateOnly(
                'receipt',
                ['receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:2048']],
                attributes: ['receipt' => __('expenses.fields.receipt')],
            );
        } catch (ValidationException $e) {
            $this->receipt = null;
            throw $e;
        }
    }

    public function removeReceipt(): void
    {
        $this->authorize('expense.create');
        $this->receipt = null;
        $this->resetErrorBag('receipt');
    }

    public function save(ExpenseService $svc): void
    {
        $this->authorize('expense.create');
        if ($this->savedNo !== '') { // double click after success
            return;
        }
        $this->resetErrorBag();
        if (! ctype_digit($this->categoryId)) {
            $this->addError('categoryId', __('expenses.errors.category_required'));
        }
        if (! ctype_digit($this->accountId)) {
            $this->addError('accountId', __('expenses.errors.account_required'));
        }
        $amount = $this->num($this->amount);
        if (! $this->isAmount($amount)) {
            $this->addError('amount', __('expenses.errors.amount_invalid'));
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        try {
            $result = $svc->create(new ExpenseData(
                categoryId: (int) $this->categoryId,
                accountId: (int) $this->accountId,
                amount: $amount,
                date: $this->date,
                note: trim($this->note) ?: null,
                token: $this->token,
            ), auth()->user(), $this->receipt);
        } catch (ValidationException $e) {
            $this->addExpenseErrors($e);

            return;
        } catch (ExpenseRuleException $e) {
            $this->addError('form', $this->ruleText($e));

            return;
        } catch (AuthorizationException) {
            $this->addError('form', __('expenses.errors.forbidden'));

            return;
        }

        $this->savedNo = $result->expense->expense_no;
        $this->savedLowBalance = $result->lowBalance;
        $this->savedOldDate = $result->oldDate;
        $this->receipt = null;
        $this->dispatch('toast', type: 'ok', message: __('expenses.toast.created', ['no' => $this->savedNo]));
    }

    public function render(ExpenseService $svc, ExpenseCategoryService $categories, AccountService $accounts): View
    {
        $this->authorize('expense.create');
        $q = mb_strtolower(trim($this->categorySearch));
        // the chosen category stays in the list even when the search would hide it
        $options = $categories->active()->filter(fn ($c) => $q === ''
            || (string) $c->id === $this->categoryId
            || str_contains(mb_strtolower($c->name_en.' '.$c->name_bn), $q));
        $image = $this->receipt && ! $this->getErrorBag()->has('receipt') && str_starts_with((string) $this->receipt->getMimeType(), 'image/');

        return view('livewire.expenses.form', [
            'categories' => $options,
            'accountList' => $accounts->list(['active' => true]),
            'warnings' => $svc->warnings(ctype_digit($this->accountId) ? (int) $this->accountId : null, $this->num($this->amount), $this->date),
            'preview' => $image ? $this->receipt->temporaryUrl() : null,
        ])->extends('layouts.app')->layoutData(['title' => __('expenses.title.create')]);
    }
}
