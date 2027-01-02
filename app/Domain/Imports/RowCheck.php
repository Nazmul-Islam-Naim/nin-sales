<?php

namespace App\Domain\Imports;

use App\Support\Numeric;
use Illuminate\Support\Carbon;

/** One file row being checked: raw text in, clean data plus reasons out. Column names are the file headers. */
class RowCheck
{
    /** @var array<string, mixed> */
    public array $data = [];

    /** @var list<string> */
    public array $errors = [];

    /** @var list<string> */
    public array $warnings = [];

    /** @param array<string, string> $raw */
    public function __construct(public readonly int $row, public readonly array $raw) {}

    public function ok(): bool
    {
        return $this->errors === [];
    }

    /** @param array<string, string|int> $params */
    public function fail(string $column, string $key, array $params = []): void
    {
        $this->errors[] = $column.': '.__('imports.reasons.'.$key, $this->shown($params));
    }

    /** @param array<string, string|int> $params */
    public function warn(string $column, string $key, array $params = []): void
    {
        $this->warnings[] = $column.': '.__('imports.reasons.'.$key, $this->shown($params));
    }

    /** Counts follow the language; names are shown as written. */
    private function shown(array $params): array
    {
        return array_map(fn (string|int $p): string => is_int($p) ? Numeric::format($p) : $p, $params);
    }

    public function text(string $column, int $max, bool $required = false): ?string
    {
        $v = $this->raw[$column] ?? '';
        if ($v === '') {
            $required && $this->fail($column, 'required');

            return null;
        }
        if (mb_strlen($v) > $max) {
            $this->fail($column, 'too_long', ['max' => $max]);
        }

        return $v;
    }

    /** Non-negative decimal; null when empty or wrong (a wrong one is already reported). */
    public function number(string $column, int $digits, int $scale, bool $required = false, bool $positive = false): ?string
    {
        $v = $this->digits($this->raw[$column] ?? '');
        $v = str_replace(',', '', $v);
        if ($v === '') {
            $required && $this->fail($column, 'required');

            return null;
        }
        if (str_starts_with($v, '-')) {
            $this->fail($column, 'negative');

            return null;
        }
        if (! preg_match('/^\d{1,'.$digits.'}(\.\d{1,'.$scale.'})?$/', $v)) {
            $this->fail($column, 'number', ['scale' => $scale]);

            return null;
        }
        if ($positive && bccomp($v, '0', $scale) === 0) {
            $this->fail($column, 'positive');

            return null;
        }

        return bcadd($v, '0', $scale);
    }

    public function yesNo(string $column, bool $default): bool
    {
        $v = mb_strtoupper($this->raw[$column] ?? '');
        if ($v !== '' && $v !== 'Y' && $v !== 'N') {
            $this->fail($column, 'yes_no');
        }

        return $v === '' ? $default : $v === 'Y';
    }

    /** YYYY-MM-DD text, or the serial number Excel stores in a real date cell. */
    public function date(string $column, bool $required = false): ?string
    {
        $v = $this->digits($this->raw[$column] ?? '');
        if ($v === '') {
            $required && $this->fail($column, 'required');

            return null;
        }
        if (preg_match('/^\d{5}(\.\d+)?$/', $v)) {
            return Carbon::create(1899, 12, 30)->addDays((int) $v)->toDateString();
        }
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 1900) {
            $this->fail($column, 'date');

            return null;
        }

        return $v;
    }

    private function digits(string $v): string
    {
        return strtr($v, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }
}
