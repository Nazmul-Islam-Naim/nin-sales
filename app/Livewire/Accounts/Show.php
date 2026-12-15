<?php

namespace App\Livewire\Accounts;

// contract: 009-cash-bank-accounts v2

use App\Domain\Accounts\AccountBalance;
use App\Domain\Accounts\AccountRuleException;
use App\Domain\Accounts\AccountService;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public int $accountId = 0;

    public string $from = '';

    public string $to = '';

    /** '' | deactivate */
    public string $dialog = '';

    public string $dialogError = '';

    public function mount(mixed $account = null): void
    {
        $this->authorize('account.view');
        $this->accountId = (int) (is_object($account) ? $account->getKey() : $account);
        app(AccountService::class)->find($this->accountId); // 404 for an unknown id
        $this->from = Carbon::today()->subDays(90)->toDateString();
        $this->to = Carbon::today()->toDateString();
    }

    public function open(): void
    {
        $this->authorize('account.manage');
        $this->dialog = 'deactivate';
        $this->dialogError = '';
    }

    public function closeDialog(): void
    {
        $this->dialog = '';
        $this->dialogError = '';
    }

    public function setActive(bool $active, AccountService $svc): void
    {
        $this->authorize('account.manage');
        try {
            $svc->setActive($svc->find($this->accountId), $active, auth()->user());
        } catch (AccountRuleException $e) {
            $this->dialogError = __($e->getMessage());

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __($active ? 'accounts.reactivated' : 'accounts.deactivated'));
    }

    private function parse(string $d, Carbon $fallback): Carbon
    {
        try {
            return $d !== '' ? Carbon::parse($d) : $fallback;
        } catch (\Throwable) {
            return $fallback;
        }
    }

    public function render(AccountService $svc, AccountBalance $balance): View
    {
        $this->authorize('account.view');
        $a = $svc->find($this->accountId);
        $from = $this->parse($this->from, Carbon::today()->subDays(90))->startOfDay();
        $to = $this->parse($this->to, Carbon::today())->endOfDay();
        $rangeBad = $from->gt($to);
        $b = $balance->for([$a->id])[$a->id] ?? ['opening' => '0.00', 'in' => '0.00', 'out' => '0.00', 'balance' => '0.00'];

        return view('livewire.accounts.show', [
            'a' => $a,
            'b' => $b,
            'history' => $rangeBad ? ['opening' => '0.00', 'rows' => [], 'closing' => '0.00'] : $svc->history($a, $from, $to),
            'rangeBad' => $rangeBad,
            'canManage' => auth()->user()->can('account.manage'),
            'canTransfer' => auth()->user()->can('account.transfer'),
        ])->extends('layouts.app')->layoutData(['title' => __('accounts.detail_title')]);
    }
}
