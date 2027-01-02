<?php

namespace App\Livewire\CashBook;

// spec: 023-cash-book-and-cash-count (L12)

use App\Domain\Accounts\AccountService;
use App\Domain\CashBook\CashCountException;
use App\Domain\CashBook\CashCountService;
use App\Livewire\Payments\UiHelpers;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Count extends Component
{
    use UiHelpers, WithPagination;

    #[Url(as: 'account', except: '')]
    public string $accountId = '';

    #[Url(except: '')]
    public string $date = '';

    public string $counted = '';

    public string $note = '';

    public string $accountFilter = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public function mount(AccountService $accounts): void
    {
        $this->authorize('account.cash_count');
        $this->accountId = ctype_digit($this->accountId) ? $this->accountId : (string) $accounts->picker()->first()?->id;
        $this->date = $this->date ?: today()->toDateString();
    }

    public function updated(string $name): void
    {
        $this->resetErrorBag([$name, 'form']);
        if (in_array($name, ['accountFilter', 'dateFrom', 'dateTo'], true)) {
            $this->resetPage();
        }
    }

    public function save(CashCountService $svc): void
    {
        $this->authorize('account.cash_count');
        $this->resetErrorBag();
        try {
            $svc->record((int) $this->accountId, $this->date, $this->num($this->counted), $this->note, auth()->user());
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return;
        } catch (CashCountException $e) {
            $this->addError('form', $this->ruleText($e));

            return;
        }
        $this->reset('counted', 'note');
        $this->dispatch('toast', type: 'ok', message: __('cash_book.toast.counted'));
    }

    public function render(CashCountService $svc, AccountService $accounts): View
    {
        $this->authorize('account.cash_count');
        $picker = $accounts->picker()->pluck('name', 'id');
        $day = fn (string $d) => Carbon::hasFormat($d, 'Y-m-d') ? $d : null;
        $system = $day($this->date) && $picker->has((int) $this->accountId) ? $svc->systemBalance((int) $this->accountId, $this->date) : null;
        $counted = $this->num($this->counted);

        return view('livewire.cash-book.count', [
            'accounts' => $picker,
            'system' => $system,
            'difference' => $system !== null && $this->isAmount($counted) ? bcsub($counted, $system, 2) : null,
            'counts' => $svc->search(['account_id' => (int) $this->accountFilter ?: null, 'from' => $day($this->dateFrom), 'to' => $day($this->dateTo)], auth()->user()),
        ])->extends('layouts.app')->layoutData(['title' => __('cash_book.title.count')]);
    }
}
