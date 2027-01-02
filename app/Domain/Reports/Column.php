<?php

namespace App\Domain\Reports;

use App\Support\Money;
use App\Support\Numeric;

/** One table column. type: text | badge | money | qty | int | date | datetime | month. */
final readonly class Column
{
    public string $label;

    public function __construct(public string $key, public string $type = 'text', ?string $label = null)
    {
        $this->label = $label ?? __('reports.columns.'.$key);
    }

    public function right(): bool
    {
        return $this->numeric();
    }

    public function numeric(): bool
    {
        return in_array($this->type, ['money', 'qty', 'int'], true);
    }

    public function text(mixed $cell): string
    {
        if (is_array($cell) && isset($cell['text'])) {
            return $cell['text'];
        }
        $v = self::raw($cell);
        if ($v === null || $v === '') {
            return '—';
        }

        return match ($this->type) {
            'money' => (float) $v < 0 ? '−'.Money::format(ltrim((string) $v, '-')) : Money::format($v),
            'qty' => Numeric::format(str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v),
            'int' => Numeric::format((int) $v),
            'date', 'datetime' => Numeric::format($v, $this->type),
            'month' => trim(strstr(Numeric::format($v.'-01', 'date'), ' ')),
            default => (string) $v,
        };
    }

    /** The plain value inside a cell, for sorting and totals. */
    public static function raw(mixed $cell): mixed
    {
        return is_array($cell) ? ($cell['v'] ?? null) : $cell;
    }
}
