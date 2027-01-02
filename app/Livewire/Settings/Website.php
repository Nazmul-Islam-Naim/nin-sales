<?php

namespace App\Livewire\Settings;

// spec: 029-public-catalog-website

use App\Domain\Settings\SettingService;
use App\Domain\Shop\CatalogQuery;
use Illuminate\View\View;
use Livewire\Component;

class Website extends Component
{
    public bool $enabled = false;

    public function mount(SettingService $s): void
    {
        $this->authorize('settings.manage');
        $this->enabled = $s->bool('website_enabled');
    }

    public function save(SettingService $s): void
    {
        $this->authorize('settings.manage');
        $s->set('website_enabled', $this->enabled ? '1' : '0', auth()->user());
        $this->dispatch('toast', type: 'ok', message: __($this->enabled ? 'settings.website.saved_on' : 'settings.website.saved_off'));
    }

    public function render(CatalogQuery $catalog): View
    {
        $this->authorize('settings.manage');

        return view('livewire.settings.website', ['count' => $catalog->count(), 'url' => route('shop.index')])
            ->extends('layouts.app')
            ->layoutData(['title' => __('settings.website.title')]);
    }
}
