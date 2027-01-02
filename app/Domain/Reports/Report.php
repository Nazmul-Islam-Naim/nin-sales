<?php

namespace App\Domain\Reports;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;

/** One report: who may open it, its filters, and its figures as plain data. Nothing here knows about the page or the print. */
abstract class Report
{
    /** URL name, also the language key under reports.names. */
    abstract public function key(): string;

    /** sales | money | stock | other */
    abstract public function group(): string;

    /** @return list<string> all needed */
    abstract public function permissions(): array;

    abstract public function run(ReportFilter $f): ReportResult;

    /** false = figures are as of now and no date filter is shown. */
    public function dated(): bool
    {
        return true;
    }

    /** false hides the report from everyone, e.g. VAT while the tax mode is off. */
    public function available(): bool
    {
        return true;
    }

    /** @return array<string, array<int|string, string>|null> filter => options (first is the default), null = an amount */
    public function filters(): array
    {
        return [];
    }

    final public function allowed(User $by): bool
    {
        return $this->available() && array_all($this->permissions(), fn (string $p) => Gate::forUser($by)->allows($p));
    }

    /**
     * Default range is this month. Unknown options fall back to the default.
     *
     * @param  array<string, mixed>  $extra
     * @return ReportFilter|null null = the date range is not valid
     */
    final public function filter(string $from, string $to, array $extra, User $by): ?ReportFilter
    {
        $month = Period::preset('month');
        $from = $from !== '' ? $from : $month->from;
        $to = $to !== '' ? $to : $month->to;
        if (! $this->dated()) {
            [$from, $to] = [today()->toDateString(), today()->toDateString()];
        }
        if (! Carbon::hasFormat($from, 'Y-m-d') || ! Carbon::hasFormat($to, 'Y-m-d') || $from > $to) {
            return null;
        }
        $clean = [];
        foreach ($this->filters() as $key => $options) {
            $v = is_scalar($extra[$key] ?? null) ? trim((string) $extra[$key]) : '';
            $clean[$key] = $options === null
                ? (preg_match('/^\d{1,10}(\.\d{1,2})?$/', $v) ? $v : '')
                : (array_key_exists($v, $options) ? $v : (string) array_key_first($options));
        }

        return new ReportFilter(new Period($from, $to), $clean, $by);
    }

    protected static function name(object $r): string
    {
        return (string) (app()->getLocale() === 'bn' && $r->name_bn ? $r->name_bn : $r->name_en);
    }

    /** @param iterable<string> $keys @return array<string, string> */
    protected static function options(string $filter, iterable $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = __("reports.options.$filter.".($k === '' ? 'all' : $k));
        }

        return $out;
    }
}
