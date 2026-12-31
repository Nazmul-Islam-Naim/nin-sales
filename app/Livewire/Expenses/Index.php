<?php

namespace App\Livewire\Expenses;

// contract: 017-expense v2

use App\Domain\Accounts\AccountService;
use App\Domain\Expenses\ExpenseCategoryService;
use App\Domain\Expenses\ExpenseQuery;
use App\Domain\Expenses\ExpenseService;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: '')]
    public string $accountFilter = '';

    #[Url(except: '')]
    public string $dateFrom = '';

    #[Url(except: '')]
    public string $dateTo = '';

    /** '' | active | void */
    #[Url(except: '')]
    public string $status = '';

    #[Url(except: false)]
    public bool $withReceipt = false;

    public function mount(): void
    {
        $this->authorize('expense.view');
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['category', 'accountFilter', 'dateFrom', 'dateTo', 'status', 'withReceipt'], true)) {
            $this->resetPage();
        }
    }

    public function render(ExpenseService $svc, ExpenseQuery $query, ExpenseCategoryService $categories, AccountService $accounts): View
    {
        $this->authorize('expense.view');
        $date = fn (string $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : null;
        $filters = [
            'category_id' => ctype_digit($this->category) ? (int) $this->category : null,
            'account_id' => ctype_digit($this->accountFilter) ? (int) $this->accountFilter : null,
            'from' => $date($this->dateFrom),
            'to' => $date($this->dateTo),
            'status' => in_array($this->status, ['active', 'void'], true) ? $this->status : null,
            'with_receipt' => $this->withReceipt,
        ];
        $u = auth()->user();

        return view('livewire.expenses.index', [
            'expenses' => $svc->search($filters, 25),
            'total' => $query->filteredTotal($filters),
            'categories' => $categories->all(),
            'accountNames' => $accounts->list()->pluck('name', 'id'),
            'canCreate' => $u->can('expense.create'),
            'canManage' => $u->can('expense.manage'),
            'filtered' => array_filter($filters) !== [],
        ])->extends('layouts.app')->layoutData(['title' => __('expenses.title.index')]);
    }
}
