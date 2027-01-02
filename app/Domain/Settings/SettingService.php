<?php

namespace App\Domain\Settings;

use App\Models\Setting;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class SettingService
{
    /** @var array<string,string|null>|null request-local cache of stored rows, cleared on write */
    private ?array $rows = null;

    public function __construct(private AuditService $audit) {}

    /** @return array<string, array{0:string,1:mixed,2:list<mixed>,3:bool}> key => [type, default, rules, secret] */
    public static function registry(): array
    {
        $s = fn (int $max) => ['nullable', 'string', "max:$max"];

        return [
            'company_name' => ['string', '', $s(150), false],
            'company_address' => ['string', '', $s(300), false],
            'company_phone' => ['string', '', $s(30), false],
            'logo_path' => ['string', null, ['nullable', 'string', 'max:255'], false],
            'bin' => ['string', null, ['nullable', 'digits_between:9,13'], false],
            'tax_mode' => ['string', 'off', ['required', 'in:off,registered,turnover'], false],
            'prices_include_vat' => ['string', '0', ['required', 'in:0,1'], false],
            'turnover_tax_rate' => ['string', '4.00', ['required', 'regex:/^\d{1,2}(\.\d{1,2})?$/'], false],
            'currency_symbol' => ['string', '৳', ['required', 'string', 'max:5'], false],
            'invoice_footer' => ['string', '', $s(500), false],
            'invoice_language' => ['string', 'bn', ['required', 'in:bn,en'], false],
            'default_language' => ['string', 'bn', ['required', 'in:bn,en'], false],
            'website_enabled' => ['string', '0', ['required', 'in:0,1'], false], // spec 029
            'credit_limit_mode' => ['string', 'warn', ['required', 'in:warn,approval,block'], false], // spec 031
            // spec 032
            'reminder_template' => ['string', 'প্রিয় {shop}, আপনার কাছে আমাদের বাকি {due} টাকা। সুবিধামতো পরিশোধ করলে উপকৃত হব। ধন্যবাদ, {company}', $s(500), false],
            'sms_enabled' => ['string', '0', ['required', 'in:0,1'], false],
            'sms_url' => ['string', '', $s(300), false],
            'sms_method' => ['string', 'post', ['required', 'in:get,post'], false],
            'sms_phone_field' => ['string', 'to', ['required', 'string', 'max:50'], false],
            'sms_text_field' => ['string', 'message', ['required', 'string', 'max:50'], false],
            'sms_phone_prefix' => ['string', '0', ['required', 'in:0,88'], false],
            'sms_params' => ['string', '', $s(6000), true], // encrypted, holds the API key
            'sms_success' => ['string', '', $s(100), false],
            'login_max_attempts' => ['int', 5, ['required', 'integer', 'between:3,10'], false],
            'login_lock_minutes' => ['int', 15, ['required', 'integer', 'between:5,60'], false],
            'expiry_warning_days' => ['int', 30, ['required', 'integer', 'between:1,180'], false],
            'old_date_warning_days' => ['int', 30, ['required', 'integer', 'between:1,365'], false],
        ];
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $reg = self::registry()[$key] ?? throw new InvalidArgumentException("Unknown setting [$key]");
        $raw = $this->rows()[$key] ?? null;
        if ($raw === null) {
            return $reg[1];
        }
        $value = $this->cast($reg, $raw);

        return Validator::make([$key => $value], [$key => $reg[2]])->fails() ? $reg[1] : $value;
    }

    public function int(string $key): int
    {
        return (int) $this->get($key);
    }

    public function string(string $key): string
    {
        return (string) $this->get($key);
    }

    public function bool(string $key): bool
    {
        return filter_var($this->get($key), FILTER_VALIDATE_BOOL);
    }

    public function set(string $key, mixed $value, User $by): void
    {
        $this->setMany([$key => $value], $by);
    }

    public function reset(string $key, User $by): void
    {
        $this->set($key, self::registry()[$key][1] ?? throw new InvalidArgumentException("Unknown setting [$key]"), $by);
    }

    /** One transaction; one audit row per changed key (the key rides in old/new values; see audit()). The VAT screen passes its own action. */
    public function setMany(array $values, User $by, string $action = AuditAction::SETTINGS_CHANGED): void
    {
        $reg = self::registry();
        foreach (array_keys($values) as $key) {
            isset($reg[$key]) || throw new InvalidArgumentException("Unknown setting [$key]");
        }
        $errors = [];
        foreach ($values as $key => $value) {
            $v = Validator::make([$key => $value], [$key => $reg[$key][2]]);
            $v->fails() && $errors[$key] = $v->errors()->get($key);
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        try {
            DB::transaction(function () use ($values, $by, $reg, $action) {
                foreach ($values as $key => $value) {
                    $old = $this->get($key);
                    $new = $this->cast($reg[$key], $value);
                    if ($old === $new) {
                        continue;
                    }
                    Setting::updateOrCreate(['key' => $key], ['value' => $new === null ? null : (string) $new, 'updated_by' => $by->id]);
                    $this->audit($key, $old, $new, $reg[$key][3], $action);
                }
            });
        } finally {
            $this->rows = null;
        }
    }

    /**
     * audit_logs.entity_id is a bigint and a setting is keyed by a string, so the subject is an unsaved
     * Setting (entity_type 'setting', entity_id null) and the key is the field name inside old/new values.
     * A secret key records only the key name, never the values.
     */
    private function audit(string $key, mixed $old, mixed $new, bool $secret, string $action = AuditAction::SETTINGS_CHANGED): void
    {
        $this->audit->record(
            $action,
            new Setting,
            $secret ? [] : [$key => $old],
            $secret ? ['key' => $key] : [$key => $new],
        );
    }

    /** Normalises to the registry type; null/'' fall back to the default (so a cleared string reads as its default). */
    private function cast(array $reg, mixed $v): mixed
    {
        if ($v === null || ($v === '' && $reg[1] !== '')) {
            return $reg[1] === '' ? '' : null;
        }

        return $reg[0] === 'int' && is_numeric($v) ? (int) $v : (string) $v;
    }

    private function rows(): array
    {
        return $this->rows ??= Setting::pluck('value', 'key')->all();
    }
}
