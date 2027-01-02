<?php

namespace App\Livewire\Accounts;

// contract: 009-cash-bank-accounts v2

use App\Domain\Accounts\AccountService;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class Index extends Component
{
    /** '' (all) | active | inactive */
    #[Url(except: '')]
    public string $status = '';

    /** '' (all) | cash | bank | mobile */
    #[Url(except: '')]
    public string $type = '';

    public function mount(): void
    {
        $this->authorize('account.view');
    }

    public function render(AccountService $accounts): View
    {
        $this->authorize('account.view');
        $rows = $accounts->list([
            'active' => match ($this->status) {
                'active' => true, 'inactive' => false, default => null
            },
            'type' => in_array($this->type, ['cash', 'bank', 'mobile'], true) ? $this->type : null,
        ]);
        $total = '0.00';
        foreach ($rows as $a) {
            if ($a->is_active) {
                $total = bcadd($total, $this->bal($a), 2);
            }
        }
        $user = auth()->user();

        return view('livewire.accounts.index', [
            'accounts' => $rows,
            'total' => $total,
            'canManage' => $user->can('account.manage'),
            'canTransfer' => $user->can('account.transfer'),
            'filtered' => $this->status !== '' || $this->type !== '',
        ])->extends('layouts.app')->layoutData(['title' => __('accounts.title')]);
    }

    /** ->balance is AccountBalance::for()[id] (array) or its plain balance string. */
    private function bal(object $a): string
    {
        $b = $a->balance ?? '0.00';

        return (string) (is_array($b) ? ($b['balance'] ?? '0.00') : $b);
    }
}
