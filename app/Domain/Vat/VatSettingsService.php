<?php

namespace App\Domain\Vat;

use App\Domain\Settings\SettingService;
use App\Models\User;
use App\Support\AuditAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Saves the tax settings. Existing documents keep the mode they were issued in. */
class VatSettingsService
{
    private const FIELDS = ['tax_mode', 'prices_include_vat', 'turnover_tax_rate', 'bin'];

    public function __construct(private SettingService $settings) {}

    /** @param array<string, string|null> $data any of FIELDS */
    public function save(array $data, User $by): void
    {
        Gate::forUser($by)->authorize('settings.vat');
        $values = array_intersect_key($data, array_flip(self::FIELDS));
        $mode = $values['tax_mode'] ?? $this->settings->string('tax_mode');
        $bin = array_key_exists('bin', $values) ? (string) $values['bin'] : $this->settings->string('bin');
        if ($mode === 'registered' && ! preg_match('/^\d{9,13}$/', $bin)) {
            throw ValidationException::withMessages(['bin' => __('vat.errors.bin_required')]);
        }
        if (preg_match('/^\d{1,2}(\.\d{1,2})?$/', $values['turnover_tax_rate'] ?? '')) {
            $values['turnover_tax_rate'] = bcadd($values['turnover_tax_rate'], '0', 2); // "4" and "4.00" are the same setting
        }
        $modeOnly = array_intersect_key($values, ['tax_mode' => 1]);
        DB::transaction(function () use ($values, $modeOnly, $by) {
            $this->settings->setMany(array_diff_key($values, $modeOnly), $by, AuditAction::VAT_SETTINGS_CHANGED);
            $this->settings->setMany($modeOnly, $by, AuditAction::VAT_MODE_CHANGED);
        });
    }
}
