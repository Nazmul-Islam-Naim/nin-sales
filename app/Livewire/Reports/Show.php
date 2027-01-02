<?php

namespace App\Livewire\Reports;

// spec: 027-reports (J1 to J15)

use App\Domain\Reports\Period;
use App\Domain\Reports\ReportRegistry;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** One page for every report: the report class gives the filters and figures, this only draws them. */
class Show extends Component
{
    public const PRESETS = ['today', 'week', 'month', 'last_month'];

    private const PER_PAGE = 50;

    #[Locked]
    public string $report = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    /** @var array<string, mixed> the report's own filters */
    #[Url(except: [])]
    public array $f = [];

    /** "table:column:asc|desc" */
    #[Url(except: '')]
    public string $sort = '';

    /** @var array<string, int> table => page */
    public array $pages = [];

    public function mount(string $report, ReportRegistry $reports): void
    {
        $open = $reports->open($report, auth()->user());
        $this->report = $report;
        $filter = $open->filter($this->from, $this->to, $this->f, auth()->user());
        if ($filter) {
            [$this->from, $this->to, $this->f] = [$filter->period->from, $filter->period->to, $filter->extra];
        }
    }

    public function updated(): void
    {
        $this->pages = [];
    }

    public function preset(string $name): void
    {
        $p = Period::preset(in_array($name, self::PRESETS, true) ? $name : 'month');
        [$this->from, $this->to, $this->pages] = [$p->from, $p->to, []];
    }

    public function sortBy(string $table, string $column): void
    {
        $this->sort = $this->sort === "$table:$column:desc" ? "$table:$column:asc" : "$table:$column:desc";
        $this->pages = [];
    }

    public function goTo(string $table, int $page): void
    {
        $this->pages[$table] = max(1, $page);
    }

    public function render(ReportRegistry $reports): View
    {
        $report = $reports->open($this->report, auth()->user());
        $filter = $report->filter($this->from, $this->to, $this->f, auth()->user());
        $result = $filter ? $report->run($filter) : null;
        $pagers = [];
        foreach ($result->tables ?? [] as $t) {
            $rows = $t->sorted($this->sort)->rows;
            $page = min(max(1, (int) ($this->pages[$t->key] ?? 1)), max(1, (int) ceil(count($rows) / self::PER_PAGE)));
            $pagers[$t->key] = new LengthAwarePaginator(array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE), count($rows), self::PER_PAGE, $page);
        }

        return view('livewire.reports.show', [
            'type' => $report, 'result' => $result, 'pagers' => $pagers,
            'presets' => array_combine(self::PRESETS, array_map(fn (string $n) => Period::preset($n), self::PRESETS)),
            'printUrl' => $filter ? route('reports.print', ['report' => $this->report] + array_filter(['from' => $this->from, 'to' => $this->to, 'f' => $filter->extra, 'sort' => $this->sort])) : null,
            'hub' => auth()->user()->can('report.view'),
        ])->extends('layouts.app')->layoutData(['title' => __("reports.names.{$this->report}")]);
    }
}
