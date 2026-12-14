<?php

namespace App\Livewire\Settings;

// contract: 025-settings-and-company-profile v1

use App\Domain\Settings\SettingService;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class Security extends Component
{
    /** key => [min, max] (mirrors the contract registry; the service re-validates) */
    public const FIELDS = [
        'login_max_attempts' => [3, 10],
        'login_lock_minutes' => [5, 60],
        'expiry_warning_days' => [1, 180],
        'old_date_warning_days' => [1, 365],
    ];

    /** @var array<string, string> */
    public array $values = [];

    public function mount(SettingService $s): void
    {
        $this->authorize('settings.manage');
        $this->load($s);
    }

    private function load(SettingService $s): void
    {
        foreach (self::FIELDS as $key => $_) {
            $this->values[$key] = (string) $s->int($key);
        }
    }

    public function save(SettingService $s): void
    {
        $this->authorize('settings.manage');
        $this->resetErrorBag();
        $rules = [];
        foreach (self::FIELDS as $key => [$min, $max]) {
            $rules["values.$key"] = ['required', 'integer', "between:$min,$max"];
        }
        $this->validate($rules, [], collect(self::FIELDS)->mapWithKeys(fn ($_, $k) => ["values.$k" => __("settings.security.f_$k")])->all());

        try {
            $s->setMany(array_map('intval', $this->values), auth()->user());
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $msgs) {
                $this->addError("values.$key", $msgs[0]);
            }

            return;
        }
        $this->dispatch('toast', type: 'ok', message: __('settings.security.saved'));
    }

    public function resetField(string $key, SettingService $s): void
    {
        $this->authorize('settings.manage');
        abort_unless(isset(self::FIELDS[$key]), 404);
        $this->resetErrorBag("values.$key");
        $s->reset($key, auth()->user());
        $this->values[$key] = (string) $s->int($key);
        $this->dispatch('toast', type: 'ok', message: __('settings.security.reset_done'));
    }

    public function render(): View
    {
        $this->authorize('settings.manage');
        $defaults = collect(self::FIELDS)->map(fn ($_, $k) => SettingService::registry()[$k][1])->all();

        return view('livewire.settings.security', ['fields' => self::FIELDS, 'defaults' => $defaults])
            ->extends('layouts.app')
            ->layoutData(['title' => __('settings.security.title')]);
    }
}
