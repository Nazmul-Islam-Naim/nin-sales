<?php

namespace App\Livewire\Settings;

// contract: 025-settings-and-company-profile v1

use App\Domain\Settings\CompanyService;
use App\Domain\Settings\SettingService;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;

class Company extends Component
{
    use WithFileUploads;

    public string $companyName = '';

    public string $companyAddress = '';

    public string $companyPhone = '';

    public string $bin = '';

    public string $currencySymbol = '';

    public string $invoiceFooter = '';

    public string $invoiceLanguage = 'bn';

    public string $defaultLanguage = 'bn';

    public $logo = null;

    public bool $removeLogo = false;

    /** registry key => property (also used to map service errors back to fields) */
    private const MAP = [
        'company_name' => 'companyName', 'company_address' => 'companyAddress', 'company_phone' => 'companyPhone',
        'bin' => 'bin', 'currency_symbol' => 'currencySymbol', 'invoice_footer' => 'invoiceFooter',
        'invoice_language' => 'invoiceLanguage', 'default_language' => 'defaultLanguage',
    ];

    public function mount(SettingService $s): void
    {
        $this->authorize('settings.manage');
        $this->load($s);
    }

    private function load(SettingService $s): void
    {
        foreach (self::MAP as $key => $prop) {
            $this->$prop = (string) ($s->get($key) ?? '');
        }
    }

    private function showBin(SettingService $s): bool
    {
        return $s->string('tax_mode') !== 'off';
    }

    public function updatedLogo(): void
    {
        $this->authorize('settings.manage');
        $this->resetErrorBag('logo');
        $this->removeLogo = false;
        try {
            $this->validateOnly('logo');
        } catch (ValidationException $e) {
            $this->logo = null;
            throw $e;
        }
    }

    public function clearLogo(): void
    {
        $this->authorize('settings.manage');
        $this->logo = null;
        $this->removeLogo = true;
        $this->resetErrorBag('logo');
    }

    public function undoRemove(): void
    {
        $this->authorize('settings.manage');
        $this->removeLogo = false;
    }

    protected function rules(): array
    {
        return [
            'companyName' => ['required', 'string', 'max:150'],
            'companyAddress' => ['nullable', 'string', 'max:300'],
            'companyPhone' => ['nullable', 'string', 'max:30'],
            'bin' => ['nullable', 'regex:/^\d{9,13}$/'],
            'currencySymbol' => ['required', 'string', 'min:1', 'max:5'],
            'invoiceFooter' => ['nullable', 'string', 'max:500'],
            'invoiceLanguage' => ['required', 'in:bn,en'],
            'defaultLanguage' => ['required', 'in:bn,en'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024'],
        ];
    }

    protected function validationAttributes(): array
    {
        return collect(array_flip(self::MAP))->merge(['logo' => 'logo'])
            ->mapWithKeys(fn ($key, $prop) => [$prop => __('settings.company.f_'.$key)])->all();
    }

    public function save(SettingService $s, CompanyService $company): void
    {
        $this->authorize('settings.manage');
        $this->resetErrorBag();
        $showBin = $this->showBin($s);
        if (! $showBin) {
            $this->bin = (string) ($s->get('bin') ?? '');
        }
        $this->validate();

        $data = [];
        foreach (self::MAP as $key => $prop) {
            if ($key === 'bin' && ! $showBin) {
                continue;
            }
            $data[$key] = trim($this->$prop);
        }
        if ($showBin && $data['bin'] === '') {
            $data['bin'] = null;
        }

        try {
            $company->save($data, $this->logo, $this->removeLogo, auth()->user());
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $msgs) {
                $this->addError(self::MAP[$key] ?? ($key === 'logo' ? 'logo' : 'form'), $msgs[0]);
            }

            return;
        }

        $this->logo = null;
        $this->removeLogo = false;
        $this->dispatch('toast', type: 'ok', message: __('settings.company.saved'));
    }

    public function render(SettingService $s): View
    {
        $this->authorize('settings.manage');

        return view('livewire.settings.company', [
            'showBin' => $this->showBin($s),
            'logoUrl' => ($p = $s->get('logo_path')) ? asset('storage/'.ltrim((string) $p, '/')) : null,
            'preview' => $this->logo && ! $this->getErrorBag()->has('logo') ? $this->logo->temporaryUrl() : null,
        ])
            ->extends('layouts.app')
            ->layoutData(['title' => __('settings.company.title')]);
    }
}
