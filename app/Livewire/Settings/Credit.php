<?php

namespace App\Livewire\Settings;

// spec: 031-credit-approval

use App\Domain\Credit\CreditPolicy;
use App\Domain\Settings\SettingService;
use Illuminate\View\View;
use Livewire\Component;

class Credit extends Component
{
    public string $mode = 'warn';

    public function mount(CreditPolicy $policy): void
    {
        $this->authorize('settings.manage');
        $this->mode = $policy->mode();
    }

    public function save(SettingService $s): void
    {
        $this->authorize('settings.manage');
        $s->set('credit_limit_mode', $this->mode, auth()->user());
        $this->dispatch('toast', type: 'ok', message: __('settings.credit.saved'));
    }

    public function render(): View
    {
        $this->authorize('settings.manage');

        return view('livewire.settings.credit', ['modes' => CreditPolicy::MODES])
            ->extends('layouts.app')
            ->layoutData(['title' => __('settings.credit.title')]);
    }
}
