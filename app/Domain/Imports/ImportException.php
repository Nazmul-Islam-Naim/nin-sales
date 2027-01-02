<?php

namespace App\Domain\Imports;

use RuntimeException;

/** Message is a lang key. */
class ImportException extends RuntimeException
{
    /** @param array<string, string|int> $params */
    public function __construct(string $key, public readonly array $params = [], ?\Throwable $previous = null)
    {
        parent::__construct($key, 0, $previous);
    }
}
