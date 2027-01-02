<?php

namespace App\Livewire\Settings;

// contract: 025-settings-and-company-profile v1

use App\Domain\Printing\PrinterProfileService;
use App\Domain\Settings\BackupService;
use App\Domain\Settings\SettingService;
use App\Support\Numeric;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

class Hub extends Component
{
    public function mount(): void
    {
        abort_unless(Gate::any(['settings.view', 'settings.manage']), 403);
    }

    public function render(SettingService $settings, BackupService $backups, PrinterProfileService $printers): View
    {
        abort_unless(Gate::any(['settings.view', 'settings.manage']), 403);
        $can = fn (string $p) => auth()->user()->can($p);

        $last = $can('settings.backup') ? ($backups->list()[0] ?? null) : null;
        $lastTime = $last ? Numeric::format(is_numeric($last['time']) ? date('c', (int) $last['time']) : (string) $last['time'], 'datetime') : null;
        $tax = $settings->string('tax_mode');

        // key, icon, href (null = coming soon), permission, status line
        $cards = [
            ['company', 'store', '/settings/company', 'settings.manage', $settings->string('company_name') ?: __('settings.hub.company_unset')],
            ['security', 'shield', '/settings/security', 'settings.manage', __('settings.hub.security_status', ['n' => Numeric::format($settings->int('login_max_attempts')), 'm' => Numeric::format($settings->int('login_lock_minutes'))])],
            ['backup', 'box', '/settings/backup', 'settings.backup', $lastTime ? __('settings.hub.backup_last', ['time' => $lastTime]) : __('settings.hub.backup_none')],
            ['users', 'user', '/users', 'user.manage', null],
            ['roles', 'key', '/roles', 'role.manage', null],
            ['vat', 'card', '/settings/vat', 'settings.vat', __('settings.hub.tax_mode', ['mode' => __('settings.tax_modes.'.$tax)])],
            ['credit', 'shield', '/settings/credit', 'settings.manage', __('settings.credit.modes.'.$settings->string('credit_limit_mode'))],
            ['reminders', 'clock', '/settings/reminders', 'settings.manage', __($settings->bool('sms_enabled') ? 'settings.hub.sms_on' : 'settings.hub.sms_off')],
            ['website', 'store', '/settings/website', 'settings.manage', __($settings->bool('website_enabled') ? 'settings.hub.website_on' : 'settings.hub.website_off')],
            ['printer', 'doc', '/settings/printer', 'settings.printer', $can('settings.printer') ? __('printing.hub_status', ['name' => $printers->default()->name]) : null],
        ];

        return view('livewire.settings.hub', [
            'cards' => array_values(array_filter($cards, fn ($c) => $can($c[3]))),
        ])
            ->extends('layouts.app')
            ->layoutData(['title' => __('settings.title')]);
    }
}
