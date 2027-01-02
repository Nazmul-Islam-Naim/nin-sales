<?php

namespace App\Livewire\CashBook;

// spec: 023-cash-book-and-cash-count (L3)

use App\Domain\Accounts\AccountService;
use App\Domain\CashBook\CashBookService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    private const PER_PAGE = 100;

    #[Url(as: 'account', except: '')]
    public string $accountId = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Url(except: false)]
    public bool $showVoid = false;

    public function mount(AccountService $accounts): void
    {
        $this->authorize('account.view');
        $this->accountId = ctype_digit($this->accountId) ? $this->accountId : (string) $accounts->picker()->first()?->id;
        $this->from = $this->from ?: today()->toDateString();
        $this->to = $this->to ?: today()->toDateString();
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(CashBookService $svc, AccountService $accounts): View
    {
        $this->authorize('account.view');
        $valid = Carbon::hasFormat($this->from, 'Y-m-d') && Carbon::hasFormat($this->to, 'Y-m-d') && $this->from <= $this->to && ctype_digit($this->accountId);
        $book = $valid ? $svc->forAccount((int) $this->accountId, Carbon::parse($this->from), Carbon::parse($this->to), auth()->user(), $this->showVoid) : null;
        $page = $this->getPage();

        return view('livewire.cash-book.index', [
            'book' => $book,
            'rows' => $book ? new LengthAwarePaginator(array_slice($book->rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE), count($book->rows), self::PER_PAGE, $page) : null,
            'accountNames' => $accounts->list()->pluck('name', 'id'),
            'canCount' => auth()->user()->can('account.cash_count'),
        ])->extends('layouts.app')->layoutData(['title' => __('cash_book.title.book')]);
    }
}
