<?php

namespace App\Livewire\Expenses;

// contract: 017-expense v2

use App\Livewire\Payments\UiHelpers as NumberHelpers;
use Illuminate\Validation\ValidationException;

/** Number parsing (shared with payments) and service-error mapping for the expense screens. */
trait UiHelpers
{
    use NumberHelpers {
        NumberHelpers::addServiceErrors as private addPaymentErrors;
    }

    /** @param array<string,string> $map service key => component property */
    protected function addExpenseErrors(ValidationException $e, array $map = []): void
    {
        foreach ($e->errors() as $key => $msgs) {
            $this->addError($map[$key] ?? $key, __((string) $msgs[0]));
        }
    }
}
