<?php

namespace App\Livewire\Accounts;

// contract: 009-cash-bank-accounts v2

use App\Domain\Accounts\AccountBalance;
use App\Domain\Accounts\AccountRuleException;
use App\Domain\Accounts\AccountService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Form extends Component
{
    /** service keys => component property, so service errors land on the right field */
    private const MAP = [
        'name' => 'name', 'bank_name' => 'bankName', 'account_no' => 'accountNo', 'opening_balance' => 'openingBalance',
        'opening_date' => 'openingDate', 'opening_reason' => 'reason', 'reason' => 'reason',
    ];

    #[Locked]
    public ?int $accountId = null;

    #[Locked]
    public string $type = 'bank';

    /** The choice on a new account; an existing account keeps its type. */
    public string $newType = 'bank';

    public string $name = '';

    public string $bankName = '';

    public string $accountNo = '';

    public string $openingBalance = '0';

    public string $openingDate = '';

    public bool $isActive = true;

    public string $reason = '';

    #[Locked]
    public string $origBalance = '0';

    #[Locked]
    public string $origDate = '';

    #[Locked]
    public bool $hasActivity = false;

    #[Locked]
    public bool $reasonForced = false;

    #[Locked]
    public bool $isDefault = false;

    #[Locked]
    public string $current = '0.00';

    /** '' | delete */
    public string $dialog = '';

    public string $dialogError = '';

    public function mount(mixed $account = null): void
    {
        $this->authorize('account.manage');
        if ($account !== null) {
            $this->load((int) (is_object($account) ? $account->getKey() : $account));
        }
    }

    public function updatedNewType(string $v): void
    {
        if ($this->accountId === null) {
            $this->type = $this->newType = $v === 'mobile' ? 'mobile' : 'bank';
        }
    }

    private function load(int $id): void
    {
        $svc = app(AccountService::class);
        $a = $svc->find($id);
        $this->accountId = (int) $a->id;
        $this->type = (string) $a->type;
        $this->name = (string) $a->name;
        $this->bankName = (string) $a->bank_name;
        $this->accountNo = (string) $a->account_no;
        $this->openingBalance = $this->origBalance = (string) $a->opening_balance;
        $this->openingDate = $this->origDate = $a->opening_date ? $a->opening_date->format('Y-m-d') : '';
        $this->isActive = (bool) $a->is_active;
        $this->isDefault = (bool) $a->is_default;
        $this->reason = '';
        // ponytail: activity guess = any in/out; the service decides for real (opening_reason error forces the field)
        $t = app(AccountBalance::class)->for([$a->id])[$a->id] ?? ['balance' => '0.00', 'in' => '0', 'out' => '0'];
        $this->current = (string) $t['balance'];
        $this->hasActivity = bccomp((string) $t['in'], '0', 2) !== 0 || bccomp((string) $t['out'], '0', 2) !== 0;
    }

    /** Accept Bangla digits and thousands separators in numeric inputs. */
    private function num(string $v): string
    {
        return str_replace(',', '', strtr(trim($v), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
    }

    private function openingChanged(): bool
    {
        if ($this->accountId === null) {
            return false;
        }
        $n = $this->num($this->openingBalance);

        return (is_numeric($n) && number_format((float) $n, 2, '.', '') !== number_format((float) $this->origBalance, 2, '.', ''))
            || $this->openingDate !== $this->origDate;
    }

    private function needReason(): bool
    {
        return ($this->hasActivity || $this->reasonForced) && $this->openingChanged();
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'bankName' => ['nullable', 'string', 'max:100'],
            'accountNo' => ['nullable', 'string', 'max:40'],
            'openingBalance' => ['required', 'numeric', 'min:-999999999999.99', 'max:999999999999.99'],
            'openingDate' => ['nullable', 'date'],
            'reason' => [$this->needReason() ? 'required' : 'nullable', 'string', 'max:255'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => __('accounts.name'), 'bankName' => __('accounts.bank_name'), 'accountNo' => __('accounts.account_no'),
            'openingBalance' => __('accounts.opening_balance'), 'openingDate' => __('accounts.opening_date'), 'reason' => __('accounts.reason'),
        ];
    }

    public function save(AccountService $svc): void
    {
        $this->authorize('account.manage');
        $this->resetErrorBag();
        $this->openingBalance = $this->num($this->openingBalance);
        try {
            $this->validate();
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
            $this->addError('form', __('accounts.save_failed'));

            return;
        }

        $isCash = $this->type === 'cash';
        $data = [
            'name' => trim($this->name),
            'type' => $this->type,
            'bank_name' => $isCash ? null : (trim($this->bankName) ?: null),
            'account_no' => $isCash ? null : (trim($this->accountNo) ?: null),
            'opening_balance' => $this->openingBalance,
            'opening_date' => $this->openingDate !== '' ? $this->openingDate : null,
            'is_active' => $isCash ? true : $this->isActive,
        ];
        $user = auth()->user();
        try {
            if ($this->accountId === null) {
                $a = $svc->create($data, $user);
                $created = true;
            } else {
                $a = $svc->update($svc->find($this->accountId), $data, $this->needReason() ? trim($this->reason) : null, $user);
                $created = false;
            }
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $msgs) {
                $this->reasonForced = $this->reasonForced || $key === 'opening_reason';
                $this->addError(self::MAP[$key] ?? 'form', $msgs[0]);
            }

            return;
        } catch (AuthorizationException) {
            $this->addError('form', __('accounts.forbidden'));

            return;
        } catch (AccountRuleException $e) {
            $this->addError('form', __($e->getMessage()));

            return;
        }

        $this->load((int) $a->id);
        if ($created) {
            $this->js("history.replaceState(null, '', '/accounts/{$this->accountId}/edit')");
        }
        $this->dispatch('toast', type: 'ok', message: __($created ? 'accounts.created' : 'accounts.saved'));
    }

    public function open(): void
    {
        $this->authorize('account.manage');
        $this->dialog = 'delete';
        $this->dialogError = '';
    }

    public function closeDialog(): void
    {
        $this->dialog = '';
        $this->dialogError = '';
    }

    public function delete(AccountService $svc): mixed
    {
        $this->authorize('account.manage');
        abort_if($this->accountId === null, 404);
        try {
            $svc->delete($svc->find($this->accountId), auth()->user());
        } catch (AccountRuleException $e) {
            $this->dialogError = __($e->getMessage()); // cash / default / has activity: shown inline

            return null;
        }

        return $this->redirect('/accounts');
    }

    public function render(): View
    {
        $this->authorize('account.manage');

        return view('livewire.accounts.form', [
            'needReason' => $this->needReason(),
            'warnInactive' => $this->accountId !== null && ! $this->isActive && bccomp($this->current, '0', 2) !== 0,
        ])->extends('layouts.app')->layoutData(['title' => __($this->accountId ? 'accounts.edit_title' : 'accounts.create_title')]);
    }
}
