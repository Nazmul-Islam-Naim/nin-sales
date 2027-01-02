<?php

namespace App\Livewire\OtherMoney;

use App\Domain\Accounts\AccountService;
use App\Domain\Expenses\ExpenseService;
use App\Domain\OtherMoney\OtherMoneyRuleException;
use App\Livewire\Payments\UiHelpers;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** List, add dialog and void dialog shared by other income (L10) and owner money (L11). spec: 021-other-income-and-owner-money */
abstract class EntryPage extends Component
{
    use UiHelpers, WithPagination;

    #[Url(except: '')]
    public string $accountFilter = '';

    #[Url(except: '')]
    public string $dateFrom = '';

    #[Url(except: '')]
    public string $dateTo = '';

    /** '' | active | void */
    #[Url(except: '')]
    public string $status = '';

    /** '' | add | void */
    #[Locked]
    public string $dialog = '';

    #[Locked]
    public int $voidId = 0;

    #[Locked]
    public string $voidNo = '';

    public string $type = '';

    public string $title = '';

    public string $accountId = '';

    public string $amount = '';

    public string $date = '';

    public string $note = '';

    public string $reason = '';

    public string $token = '';

    /** income | owner: permission prefix, language group and view switch */
    abstract protected function kind(): string;

    /** Saves the add form and returns the toast text. */
    abstract protected function store(): string;

    abstract protected function voidEntry(int $id, string $reason): void;

    abstract protected function numberOf(int $id): string;

    /** @return array<string, mixed> rows and totals for the view */
    abstract protected function listing(array $filters): array;

    private function allow(): void
    {
        $this->authorize($this->kind().'.manage');
    }

    public function mount(): void
    {
        $this->allow();
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['accountFilter', 'dateFrom', 'dateTo', 'status'], true)) {
            $this->resetPage();
        }
        $this->resetErrorBag($name); // a corrected field must not keep its old error
    }

    public function openAdd(AccountService $accounts): void
    {
        $this->allow();
        $this->closeDialog();
        $this->accountId = (string) $accounts->picker()->first()?->id;
        $this->date = today()->toDateString();
        $this->token = (string) Str::uuid();
        $this->dialog = 'add';
    }

    public function openVoid(int $id): void
    {
        $this->allow();
        $this->closeDialog();
        [$this->voidNo, $this->voidId, $this->dialog] = [$this->numberOf($id), $id, 'void'];
    }

    public function closeDialog(): void
    {
        $this->reset('dialog', 'voidId', 'voidNo', 'type', 'title', 'accountId', 'amount', 'date', 'note', 'reason', 'token');
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $this->allow();
        if ($this->dialog === 'add') { // otherwise: double click after success
            $this->attempt(fn () => $this->store());
        }
    }

    public function confirmVoid(): void
    {
        $this->allow();
        if ($this->dialog === 'void') {
            $this->attempt(function () {
                $this->voidEntry($this->voidId, $this->reason);

                return __('other_money.toast.voided', ['no' => $this->voidNo]);
            });
        }
    }

    /** @param callable(): string $work */
    private function attempt(callable $work): void
    {
        $this->resetErrorBag();
        try {
            $message = $work();
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return;
        } catch (OtherMoneyRuleException $e) {
            $this->addError('form', $this->ruleText($e));

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: $message);
    }

    public function render(AccountService $accounts, ExpenseService $expenses): View
    {
        $this->allow();
        $date = fn (string $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : null;
        $filters = [
            'account_id' => ctype_digit($this->accountFilter) ? (int) $this->accountFilter : null,
            'from' => $date($this->dateFrom), 'to' => $date($this->dateTo),
            'status' => in_array($this->status, ['active', 'void'], true) ? $this->status : null,
        ];

        return view('livewire.other-money.index', $this->listing($filters) + [
            'kind' => $this->kind(),
            'filtered' => array_filter($filters) !== [],
            'accountNames' => $accounts->list()->pluck('name', 'id'),
            'accounts' => $this->dialog === 'add' ? $accounts->picker()->pluck('name', 'id') : collect(),
            'warnings' => $this->dialog === 'add'
                ? $expenses->warnings(ctype_digit($this->accountId) ? (int) $this->accountId : null, $this->num($this->amount), $this->date)
                : ['low_balance' => false, 'old_date' => false, 'balance' => null],
        ])->extends('layouts.app')->layoutData(['title' => __('other_money.'.$this->kind().'.title')]);
    }
}
