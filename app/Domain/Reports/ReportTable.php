<?php

namespace App\Domain\Reports;

/**
 * A cell is a plain value or ['v' => value, 'text' => shown text, 'url' => link, 'tone' => badge status]. A row with
 * '_strong' is a result line. Figures the user may not see are never put here: the column is left out or the cell says hidden.
 */
final readonly class ReportTable
{
    /**
     * @param  list<Column>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $totals  column key => value, over all rows
     */
    public function __construct(public string $key, public array $columns, public array $rows, public array $totals = [], public ?string $title = null, public bool $sortable = true) {}

    /** @param string $sort "table:column:asc|desc"; anything unknown keeps the report's own order */
    public function sorted(string $sort): self
    {
        [$table, $key, $dir] = array_pad(explode(':', $sort), 3, '');
        $column = array_find($this->columns, fn (Column $c) => $c->key === $key);
        if (! $this->sortable || $table !== $this->key || ! $column) {
            return $this;
        }
        $value = fn (array $row) => ($v = Column::raw($row[$key] ?? null)) === null || $v === '' ? null : ($column->numeric() ? (float) $v : mb_strtolower((string) $v));
        $sign = $dir === 'desc' ? -1 : 1;
        $rows = $this->rows;
        usort($rows, function (array $a, array $b) use ($value, $sign) {
            [$x, $y] = [$value($a), $value($b)];

            return $x === null || $y === null ? ($x === null) <=> ($y === null) : $sign * ($x <=> $y); // empty cells stay last
        });

        return new self($this->key, $this->columns, $rows, $this->totals, $this->title, $this->sortable);
    }

    /** @param list<string> $keys @return array<string, string> exact sums of money and quantity columns */
    public static function sum(array $rows, array $keys): array
    {
        $out = array_fill_keys($keys, '0');
        foreach ($rows as $row) {
            foreach ($keys as $k) {
                $out[$k] = bcadd($out[$k], (string) (Column::raw($row[$k] ?? null) ?? '0'), 3);
            }
        }

        return $out;
    }
}
