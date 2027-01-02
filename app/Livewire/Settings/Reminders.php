<?php

namespace App\Livewire\Settings;

// spec: 032-due-reminders

use App\Domain\Reminders\ReminderService;
use App\Domain\Reminders\ReminderText;
use App\Domain\Reminders\SmsGateway;
use App\Domain\Retailers\RetailerService;
use App\Domain\Settings\SettingService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Livewire\Component;

class Reminders extends Component
{
    private const PLAIN = ['template' => 'reminder_template', 'url' => 'sms_url', 'method' => 'sms_method', 'phoneField' => 'sms_phone_field', 'textField' => 'sms_text_field', 'prefix' => 'sms_phone_prefix', 'success' => 'sms_success'];

    public string $template = '';

    public bool $enabled = false;

    public string $url = '';

    public string $method = 'post';

    public string $phoneField = '';

    public string $textField = '';

    public string $prefix = '0';

    public string $success = '';

    /** Only ever travels to the server. Empty = keep what is saved. */
    public string $params = '';

    public string $testPhone = '';

    public function mount(SettingService $s): void
    {
        $this->authorize('settings.manage');
        $this->load($s);
    }

    private function load(SettingService $s): void
    {
        foreach (self::PLAIN as $prop => $key) {
            $this->$prop = $s->string($key);
        }
        $this->enabled = $s->bool('sms_enabled');
        $this->params = '';
    }

    public function save(SettingService $s, SmsGateway $sms): void
    {
        $this->authorize('settings.manage');
        $this->resetErrorBag();
        $this->url = trim($this->url);
        $this->validate([
            'template' => ['nullable', 'string', 'max:'.ReminderText::MAX], 'url' => [$this->enabled ? 'required' : 'nullable', 'string', 'max:300'], 'method' => ['required', 'in:get,post'],
            'phoneField' => ['required', 'regex:/^[\w.\-\[\]]{1,50}$/'], 'textField' => ['required', 'different:phoneField', 'regex:/^[\w.\-\[\]]{1,50}$/'],
            'prefix' => ['required', 'in:0,88'], 'success' => ['nullable', 'string', 'max:100'], 'params' => ['nullable', 'string', 'max:1000'],
        ], [], ['template' => __('settings.reminders.template'), 'url' => __('settings.reminders.url'), 'method' => __('settings.reminders.method'), 'phoneField' => __('settings.reminders.phone_field'), 'textField' => __('settings.reminders.text_field'), 'success' => __('settings.reminders.success'), 'params' => __('settings.reminders.params')]);
        if ($this->url !== '' && $e = SmsGateway::urlError($this->url)) {
            $this->addError('url', __($e));
        }
        $new = SmsGateway::parse($this->params);
        if (trim($this->params) !== '' && $new === []) {
            $this->addError('params', __('reminders.errors.params'));
        } elseif ($this->enabled && $new === [] && $sms->params() === []) {
            $this->addError('params', __('reminders.errors.params_missing'));
        }
        // The key must not follow a changed address to another company.
        if ($new === [] && $sms->params() !== [] && parse_url($this->url, PHP_URL_HOST) !== parse_url($s->string('sms_url'), PHP_URL_HOST)) {
            $this->addError('params', __('reminders.errors.params_again'));
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }
        $values = ['sms_enabled' => $this->enabled ? '1' : '0'];
        foreach (self::PLAIN as $prop => $key) {
            $values[$key] = trim($this->$prop);
        }
        if ($new !== []) {
            $values['sms_params'] = Crypt::encryptString(implode("\n", array_map(fn ($k, $v) => "$k=$v", array_keys($new), $new)));
        }
        $s->setMany($values, auth()->user());
        $this->load($s);
        $this->dispatch('toast', type: 'ok', message: __('settings.reminders.saved'));
    }

    /** Sends one real SMS with the saved details. */
    public function test(SettingService $s, SmsGateway $sms, ReminderText $text): void
    {
        $this->authorize('settings.manage');
        $this->resetErrorBag();
        $phone = RetailerService::normalizePhone($this->testPhone);
        if (! ReminderService::mobile($phone)) {
            $this->addError('testPhone', __('reminders.errors.phone'));

            return;
        }
        if (! $sms->configured()) {
            $this->addError('testPhone', __('reminders.errors.save_first'));

            return;
        }
        $done = RateLimiter::attempt('sms-test:'.auth()->id(), 3, function () use ($sms, $phone, $text, $s) {
            $r = $sms->send($phone, $text->fill($s->string('reminder_template'), __('settings.reminders.sample_shop'), '12500'));
            $r->status === 'sent'
                ? $this->dispatch('toast', type: 'ok', message: __('reminders.result.sent'))
                : $this->addError('testPhone', __('reminders.result.'.$r->status).' '.$r->response);
        }, 60);
        $done || $this->addError('testPhone', __('reminders.errors.test_limit'));
    }

    public function render(SettingService $s, SmsGateway $sms, ReminderText $text): View
    {
        $this->authorize('settings.manage');
        $preview = $text->fill($this->template !== '' ? $this->template : SettingService::registry()['reminder_template'][1], __('settings.reminders.sample_shop'), '12500');

        return view('livewire.settings.reminders', [
            'preview' => $preview, 'parts' => ReminderText::parts($preview), 'savedParams' => array_keys($sms->params()), 'placeholders' => ReminderText::PLACEHOLDERS, 'configured' => $sms->configured(),
        ])->extends('layouts.app')->layoutData(['title' => __('settings.reminders.title')]);
    }
}
