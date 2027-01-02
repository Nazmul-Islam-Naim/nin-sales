<?php

namespace App\Domain\Reports;

final readonly class ReportResult
{
    /**
     * @param  list<ReportTable>  $tables
     * @param  list<string>  $notes  how to read the figures
     */
    public function __construct(public array $tables, public array $notes = []) {}

    /** More columns than an upright A4 page can hold. */
    public function wide(): bool
    {
        return array_any($this->tables, fn (ReportTable $t) => count($t->columns) > 7);
    }
}
