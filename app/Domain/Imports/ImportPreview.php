<?php

namespace App\Domain\Imports;

use App\Models\ImportLog;

final class ImportPreview
{
    /** @param list<RowCheck> $rows */
    public function __construct(public readonly ImportLog $log, public readonly array $rows) {}

    public function valid(): int
    {
        return count(array_filter($this->rows, fn (RowCheck $r) => $r->ok()));
    }

    public function warned(): int
    {
        return count(array_filter($this->rows, fn (RowCheck $r) => $r->ok() && $r->warnings));
    }

    /** @return list<RowCheck> rejected rows first, then warnings, then the rest; file order inside each group */
    public function worstFirst(int $limit): array
    {
        $rank = fn (RowCheck $r) => $r->ok() ? ($r->warnings ? 1 : 2) : 0;
        $rows = $this->rows;
        usort($rows, fn (RowCheck $a, RowCheck $b) => [$rank($a), $a->row] <=> [$rank($b), $b->row]);

        return array_slice($rows, 0, $limit);
    }
}
