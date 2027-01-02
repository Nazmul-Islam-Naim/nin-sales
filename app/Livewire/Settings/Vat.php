<?php

namespace App\Livewire\Settings;

// spec: 024-vat-and-tax-mode (K2)

use App\Domain\Settings\SettingService;
use App\Domain\Vat\VatSettingsService;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class Vat extends Component
{
    public string $mode = 'off';

    public bool $includeVat = false;

    public string $turnoverRate = '';

    public string $bin = '';

    public bool $confirming = false;

    public function mount(SettingService $s): void
    {
        $this->authorize('settings.vat');
        $this->mode = $s->string('tax_mode');
        $this->includeVat = $s->bool('prices_include_vat');
        $this->turnoverRate = $s->string('turnover_tax_rate');
        $this->bin = $s->string('bin');
    }

    /** Switching a mode on is asked first; everything else saves at once. */
    public function save(SettingService $s, VatSettingsService $vat): void
    {
        $this->authorize('settings.vat');
        $this->check();
        if ($this->mode !== 'off' && $this->mode !== $s->string('tax_mode')) {
            $this->confirming = true;

            return;
        }
        $this->store($vat);
    }

    public function confirmSave(VatSettingsService $vat): void
    {
        $this->authorize('settings.vat');
        $this->confirming = false;
        $this->check();
        $this->store($vat);
    }

    public function closeDialog(): void
    {
        $this->confirming = false;
    }

    public function render(): View
    {
        $this->authorize('settings.vat');

        return view('livewire.settings.vat')->extends('layouts.app')->layoutData(['title' => __('vat.title')]);
    }

    /** Only the fields on screen are checked. */
    private function check(): void
    {
        $digits = fn (string $v) => strtr(trim($v), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
        $this->bin = $digits($this->bin);
        $this->turnoverRate = $digits($this->turnoverRate);
        $rules = ['mode' => ['required', 'in:off,registered,turnover']];
        if ($this->mode === 'registered') {
            $rules['bin'] = ['required', 'regex:/^\d{9,13}$/'];
        } elseif ($this->mode === 'turnover') {
            $rules['bin'] = ['nullable', 'regex:/^\d{9,13}$/'];
            $rules['turnoverRate'] = ['required', 'regex:/^\d{1,2}(\.\d{1,2})?$/'];
        }
        $this->validate($rules, [
            'mode.*' => __('vat.errors.mode_invalid'), 'bin.*' => __('vat.errors.bin_required'), 'turnoverRate.*' => __('vat.errors.rate_invalid'),
        ]);
    }

    private function store(VatSettingsService $vat): void
    {
        $data = ['tax_mode' => $this->mode];
        $this->mode === 'registered' && $data['prices_include_vat'] = $this->includeVat ? '1' : '0';
        $this->mode === 'turnover' && $data['turnover_tax_rate'] = $this->turnoverRate;
        $this->mode !== 'off' && $data['bin'] = $this->bin ?: null;
        try {
            $vat->save($data, auth()->user());
        } catch (ValidationException $e) {
            $this->addError('bin', collect($e->errors())->flatten()->first());

            return;
        }
        $this->dispatch('toast', type: 'ok', message: __('vat.toast.saved'));
    }
}
