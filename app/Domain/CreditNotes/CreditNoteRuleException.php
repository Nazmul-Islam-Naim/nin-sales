<?php

namespace App\Domain\CreditNotes;

use RuntimeException;

/** Message is a lang key (credit_notes.errors.*); params fill its placeholders. */
class CreditNoteRuleException extends RuntimeException
{
    public function __construct(public readonly string $key, public readonly array $params = [])
    {
        parent::__construct($key);
    }
}
