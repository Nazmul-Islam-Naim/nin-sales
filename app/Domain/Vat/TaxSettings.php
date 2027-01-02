<?php

namespace App\Domain\Vat;

use App\Domain\Settings\SettingService;
use App\Models\Invoice;

/** Read-only view of the tax settings (spec 024). SettingService keeps the request-local cache. */
class TaxSettings
{
    public function __construct(private SettingService $settings) {}

    /** @return 'off'|'registered'|'turnover' */
    public function mode(): string
    {
        return $this->settings->string('tax_mode');
    }

    public function isOn(): bool
    {
        return $this->mode() !== 'off';
    }

    /** False while VAT never touched a sale: then no screen may mention it. Stays true after the mode is switched off again. */
    public function everUsed(): bool
    {
        return $this->isOn() || Invoice::where('vat_total', '>', 0)->exists();
    }

    public function isRegistered(): bool
    {
        return $this->mode() === 'registered';
    }

    public function pricesIncludeVat(): bool
    {
        return $this->settings->bool('prices_include_vat');
    }

    public function turnoverRate(): string
    {
        return bcadd($this->settings->string('turnover_tax_rate'), '0', 2);
    }

    public function sellerBin(): ?string
    {
        return $this->settings->string('bin') ?: null;
    }
}
