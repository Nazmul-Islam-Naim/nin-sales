<?php

namespace App\Domain\Imports;

use Illuminate\Database\Eloquent\Model;

/** Opening due of an existing retailer or supplier; one time only, never over an existing amount. */
abstract class DueImporter extends Importer
{
    /** @var array<string, array{id: int, due: string}> */
    protected array $parties = [];

    /** Cleaned key of the row's party, or null when it is missing or malformed (already reported). */
    abstract protected function party(RowCheck $c): ?string;

    abstract protected function partyColumn(): string;

    protected function inspect(RowCheck $c): void
    {
        $column = $this->partyColumn();
        $party = $this->party($c);
        $found = $party === null ? null : ($this->parties[$this->key($party)] ?? null);
        if ($this->firstInFile($c, $column, $party) && $party !== null) {
            if (! $found) {
                $c->fail($column, 'party_unknown');
            } elseif (bccomp($found['due'], '0', 2) !== 0) {
                $c->fail($column, 'has_due');
            }
        }
        $date = $c->date('as_of_date', true);
        if ($date !== null && $date > today()->toDateString()) {
            $c->fail('as_of_date', 'future');
        }
        $c->data = ['id' => $found['id'] ?? null, 'opening_due' => $c->number('due_amount', 12, 2, true, true), 'opening_date' => $date];
    }

    /** @param iterable<object{id: int, k: string, opening_due: string}> $rows */
    protected function remember(iterable $rows): void
    {
        $this->parties = [];
        foreach ($rows as $r) {
            $this->parties[$this->key($r->k)] = ['id' => (int) $r->id, 'due' => bcadd((string) $r->opening_due, '0', 2)];
        }
    }

    protected function assertNoDue(Model $m): void
    {
        if (bccomp((string) $m->opening_due, '0', 2) !== 0) { // set by hand since the check
            throw new ImportException('imports.reasons.has_due');
        }
    }
}
