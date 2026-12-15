<?php

namespace App\Livewire\Accounts;

// contract: 009-cash-bank-accounts v2

use App\Domain\Accounts\AccountRuleException;
use App\Domain\Accounts\AccountService;
use App\Domain\Accounts\TransferService;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Transfers extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $accountFilter = '';

    #[Url(except: '')]
    public string $dateFrom = '';

    #[Url(except: '')]
    public string $dateTo = '';

    /** '' | active | void */
    #[Url(except: '')]
    public string $status = '';

    // new-transfer form (ids and scalars only)
    public string $fromId = '';

    public string $toId = '';

    public string $amount = '';

    public string $date = '';

    public string $note = '';

    /** lang key of the last save's warning (origin went negative) */
    public string $savedWarning = '';

    // void dialog
    #[Locked]
    public int $voidId = 0;

    public string $voidReason = '';

    public string $dialogError = '';

    public function mount(): void
    {
        $this->authorize('account.transfer');
        $this->date = now()->toDateString();
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['accountFilter', 'dateFrom', 'dateTo', 'status'], true)) {
            $this->resetPage();
        }
    }

    /** Accept Bangla digits and thousands separators. */
    private function num(string $v): string
    {
        return str_replace(',', '', strtr(trim($v), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
    }

    public function save(TransferService $svc): void
    {
        $this->authorize('account.transfer');
        $this->resetErrorBag();
        $this->savedWarning = '';
        $this->amount = $this->num($this->amount);
        try {
            $this->validate([
                'fromId' => ['required', 'integer'],
                'toId' => ['required', 'integer', 'different:fromId'],
                'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
                'date' => ['required', 'date'],
                'note' => ['nullable', 'string', 'max:255'],
            ], attributes: [
                'fromId' => __('accounts.from_account'), 'toId' => __('accounts.to_account'), 'amount' => __('accounts.amount'),
                'date' => __('accounts.transfer_date'), 'note' => __('accounts.note'),
            ]);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
            $this->addError('form', __('accounts.transfer_failed'));

            return;
        }

        try {
            $res = $svc->create([
                'from_account_id' => (int) $this->fromId,
                'to_account_id' => (int) $this->toId,
                'amount' => $this->amount,
                'transfer_date' => $this->date,
                'note' => trim($this->note) ?: null,
            ], auth()->user());
        } catch (ValidationException $e) {
            $map = ['from_account_id' => 'fromId', 'to_account_id' => 'toId', 'amount' => 'amount', 'transfer_date' => 'date'];
            foreach ($e->errors() as $key => $msgs) {
                $this->addError($map[$key] ?? 'form', $msgs[0]);
            }

            return;
        } catch (AuthorizationException) {
            $this->addError('form', __('accounts.forbidden'));

            return;
        } catch (AccountRuleException $e) {
            $this->addError('form', __($e->getMessage()));

            return;
        }

        $this->savedWarning = (string) ($res['warning'] ?? '');
        $this->reset('fromId', 'toId', 'amount', 'note');
        $this->date = now()->toDateString();
        $this->resetPage();
        $this->dispatch('toast', type: $this->savedWarning !== '' ? 'warn' : 'ok', message: __($this->savedWarning !== '' ? $this->savedWarning : 'accounts.transfer_created'));
    }

    public function openVoid(int $id): void
    {
        $this->authorize('account.transfer');
        $this->voidId = $id;
        $this->voidReason = '';
        $this->dialogError = '';
    }

    public function closeDialog(): void
    {
        $this->voidId = 0;
        $this->voidReason = '';
        $this->dialogError = '';
    }

    public function confirmVoid(TransferService $svc): void
    {
        $this->authorize('account.transfer');
        $this->dialogError = '';
        if (trim($this->voidReason) === '') {
            $this->dialogError = __('accounts.errors.void_reason_required');

            return;
        }
        try {
            $svc->void($svc->find($this->voidId), trim($this->voidReason), auth()->user());
        } catch (AccountRuleException $e) {
            $this->dialogError = __($e->getMessage());

            return;
        } catch (ValidationException $e) {
            $this->dialogError = (string) collect($e->errors())->flatten()->first();

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __('accounts.voided'));
    }

    /** "balance after" panel; null until two different accounts are chosen. */
    private function preview(TransferService $svc): ?array
    {
        if (! ctype_digit($this->fromId) || ! ctype_digit($this->toId) || $this->fromId === $this->toId) {
            return null;
        }
        $amt = $this->num($this->amount);
        $amt = preg_match('/^\d+(\.\d{1,2})?$/', $amt) ? $amt : '0';
        try {
            return $svc->preview((int) $this->fromId, (int) $this->toId, $amt);
        } catch (AccountRuleException|ValidationException) {
            return null;
        }
    }

    public function render(TransferService $svc, AccountService $accounts): View
    {
        $this->authorize('account.transfer');
        $page = $svc->search([
            'account_id' => ctype_digit($this->accountFilter) ? (int) $this->accountFilter : null,
            'date_from' => $this->dateFrom ?: null,
            'date_to' => $this->dateTo ?: null,
            'status' => in_array($this->status, ['active', 'void'], true) ? $this->status : null,
        ], 50);
        $all = $accounts->list()->keyBy('id'); // names incl. inactive, for the list and the filter
        $userIds = collect($page->items())->pluck('created_by')->unique()->all();

        return view('livewire.accounts.transfers', [
            'transfers' => $page,
            'names' => $all->map(fn ($a) => $a->name),
            'users' => User::whereIn('id', $userIds)->pluck('name', 'id'),
            'pickers' => $accounts->picker(),
            'all' => $all,
            'preview' => $this->preview($svc),
            'voiding' => $this->voidId ? $svc->find($this->voidId) : null,
            'filtered' => $this->accountFilter !== '' || $this->dateFrom !== '' || $this->dateTo !== '' || $this->status !== '',
        ])->extends('layouts.app')->layoutData(['title' => __('accounts.transfers_title')]);
    }
}
