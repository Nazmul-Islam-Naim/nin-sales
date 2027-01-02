<?php

namespace App\Domain\Imports;

use App\Domain\Retailers\RetailerService;
use App\Models\User;

/** One dataset. prepare() loads fresh lookups, check() judges a row without writing, apply() saves it through the normal services. */
abstract class Importer
{
    /** @var array<string, int> key => first row that used it */
    private array $seen = [];

    /** Permission the normal form for this data asks for, on top of import.run. */
    abstract public function permission(): string;

    /** @return array<string, array{0: bool, 1: string}> header => [required, example] in template order */
    abstract public function columns(): array;

    abstract protected function load(User $by): void;

    abstract protected function inspect(RowCheck $c): void;

    /** @param array<string, mixed> $data data of a RowCheck without errors; runs inside ImportService's transaction */
    abstract public function apply(array $data, User $by, int $logId): void;

    /** Lang key telling what has to be imported first, or null. */
    public function blockedBy(): ?string
    {
        return null;
    }

    /** @return array<string, list<string>> header => live dropdown values */
    public function lists(): array
    {
        return [];
    }

    public function prepare(User $by): void
    {
        $this->seen = [];
        $this->load($by);
    }

    /** @param array<string, string> $raw */
    public function check(int $row, array $raw): RowCheck
    {
        $c = new RowCheck($row, $raw);
        if (($raw[SheetReader::EXTRA] ?? '') !== '') {
            $c->errors[] = __('imports.reasons.extra_columns');
        }
        $this->inspect($c);

        return $c;
    }

    /** False (and reported) from the second use of a key in the file on. */
    protected function firstInFile(RowCheck $c, string $column, ?string $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }
        $key = $column.'|'.$this->key($value);
        if (isset($this->seen[$key])) {
            $c->fail($column, 'repeated', ['row' => $this->seen[$key]]);

            return false;
        }
        $this->seen[$key] = $c->row;

        return true;
    }

    protected function key(string $v): string
    {
        return mb_strtolower(trim($v));
    }

    /** Excel drops the leading zero when a phone is typed into a number cell. */
    protected function phone(RowCheck $c, string $column, bool $required): ?string
    {
        $raw = $c->raw[$column] ?? '';
        if ($raw === '') {
            $required && $c->fail($column, 'required');

            return null;
        }
        $p = RetailerService::normalizePhone($raw);
        if (preg_match('/^1\d{9}$/', $p)) {
            $p = '0'.$p;
        }
        if (! preg_match('/^01\d{9}$/', $p)) {
            $c->fail($column, 'phone');

            return null;
        }

        return $p;
    }
}
