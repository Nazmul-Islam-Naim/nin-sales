<?php

namespace App\Models\Concerns;

use LogicException;

/** Permanent, insert-only table: a row can be created, never changed or removed. */
trait InsertOnly
{
    public function newEloquentBuilder($query)
    {
        return new InsertOnlyBuilder($query);
    }

    public function save(array $options = [])
    {
        if ($this->exists) {
            $this->refuse();
        }

        return parent::save($options);
    }

    public function update(array $attributes = [], array $options = [])
    {
        $this->refuse();
    }

    public function delete()
    {
        $this->refuse();
    }

    public function forceDelete()
    {
        $this->refuse();
    }

    protected function refuse(): never
    {
        throw new LogicException($this->getTable().' is insert-only');
    }
}
