<?php

namespace App\Domain\Reminders;

use App\Domain\Settings\SettingService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

// spec: 032-due-reminders
/** Talks to whichever SMS company the owner set up: most of them take a phone, a text and a few fixed fields over https. */
class SmsGateway
{
    public function __construct(private SettingService $settings) {}

    public function ready(): bool
    {
        return $this->settings->bool('sms_enabled') && $this->configured();
    }

    public function configured(): bool
    {
        return $this->settings->string('sms_url') !== '' && $this->params() !== [];
    }

    /** @return array<string, string> the fixed fields, with the API key. Never show the values. */
    public function params(): array
    {
        try {
            $raw = ($v = $this->settings->string('sms_params')) === '' ? '' : Crypt::decryptString($v);
        } catch (DecryptException) { // APP_KEY changed: has to be entered again
            return [];
        }

        return self::parse($raw);
    }

    /** @return array<string, string> from lines of name=value */
    public static function parse(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\R/', $raw) as $line) {
            [$k, $v] = array_map('trim', explode('=', $line, 2)) + [1 => ''];
            if ($k !== '' && $v !== '') {
                $out[$k] = $v;
            }
        }

        return $out;
    }

    /** Null when the address may be used, otherwise a lang key. */
    public static function urlError(string $url): ?string
    {
        return is_string($r = self::resolve($url)) ? $r : null;
    }

    public function send(string $phone, string $text): SmsResult
    {
        $url = $this->settings->string('sms_url');
        $options = self::resolve($url);
        if (is_string($options)) {
            return new SmsResult('failed', __($options));
        }
        $fixed = $this->params();
        $data = [
            $this->settings->string('sms_phone_field') => ($this->settings->string('sms_phone_prefix') === '88' ? '88' : '').$phone,
            $this->settings->string('sms_text_field') => $text,
        ] + $fixed;
        try {
            $http = Http::withOptions($options + ['allow_redirects' => false])->connectTimeout(5)->timeout(15);
            $res = $this->settings->string('sms_method') === 'get' ? $http->get($url, $data) : $http->asForm()->post($url, $data);
        } catch (ConnectionException $e) { // its message can hold the full address with the key, so it is not kept
            $refused = Str::contains($e->getMessage(), ['cURL error 6:', 'cURL error 7:', 'cURL error 35:', 'cURL error 60:']);

            return new SmsResult($refused ? 'failed' : 'unknown', __($refused ? 'reminders.errors.no_connection' : 'reminders.errors.no_answer'));
        }
        $expected = $this->settings->string('sms_success');
        $ok = $res->successful() && ($expected === '' || str_contains($res->body(), $expected));
        $answer = str_replace(array_values($fixed), '***', mb_scrub($res->body()));

        return new SmsResult($ok ? 'sent' : ($res->serverError() ? 'unknown' : 'failed'), Str::limit($res->status().' '.trim(preg_replace('/\s+/u', ' ', strip_tags($answer))), 240));
    }

    /** @return array<string, mixed>|string HTTP options that keep to the address checked here, or a lang key */
    private static function resolve(string $url): array|string
    {
        if (config('services.sms.allow_local')) { // automated and local tests only
            return [];
        }
        $p = parse_url($url);
        if (! $p || ($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['user'])) {
            return 'reminders.errors.url_https';
        }
        $ip = (gethostbynamel($p['host']) ?: [null])[0];
        if (! $ip) {
            return 'reminders.errors.url_host';
        }
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return 'reminders.errors.url_private';
        }

        return ['curl' => [CURLOPT_RESOLVE => [$p['host'].':'.($p['port'] ?? 443).':'.$ip]]];
    }
}
