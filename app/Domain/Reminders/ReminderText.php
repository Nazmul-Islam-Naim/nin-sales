<?php

namespace App\Domain\Reminders;

use App\Domain\Settings\SettingService;
use App\Models\Retailer;
use Illuminate\Support\Carbon;

// spec: 032-due-reminders
class ReminderText
{
    public const PLACEHOLDERS = ['{shop}', '{due}', '{company}', '{phone}', '{date}'];

    public const MAX = 500;

    public function __construct(private SettingService $settings) {}

    public function for(Retailer $r, string $due): string
    {
        return $this->fill($this->settings->string('reminder_template'), $r->shop_name, $due);
    }

    public function fill(string $template, string $shop, string $due): string
    {
        $bangla = preg_match('/\p{Bengali}/u', $template) === 1; // the text goes to the shop, so its language counts, not the user's
        $digits = fn (string $s) => $bangla ? strtr($s, array_combine(range('0', '9'), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'])) : $s;
        $text = strtr($template, [
            '{shop}' => $shop,
            '{due}' => $digits(preg_replace('/\.00$/', '', number_format((float) $due, 2))),
            '{company}' => $this->settings->string('company_name'),
            '{phone}' => $digits($this->settings->string('company_phone')),
            '{date}' => $digits(Carbon::now()->locale($bangla ? 'bn' : 'en')->translatedFormat('d M Y')),
        ]);

        // no company name yet: do not end on the comma before it
        return mb_substr($this->settings->string('company_name') === '' ? trim($text, " \n\r\t,") : trim($text), 0, self::MAX);
    }

    /** How many SMS the company will count: 70 letters for Bangla, 160 for plain English, a little less each when joined. */
    public static function parts(string $text): int
    {
        $plain = preg_match('/[^\x0A\x0D\x20-\x7E]/', $text) !== 1;
        $n = $plain ? strlen($text) : intdiv(strlen(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')), 2);
        [$one, $joined] = $plain ? [160, 153] : [70, 67];

        return $n <= $one ? 1 : (int) ceil($n / $joined);
    }
}
