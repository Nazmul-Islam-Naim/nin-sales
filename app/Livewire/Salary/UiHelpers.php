<?php

namespace App\Livewire\Salary;

use App\Domain\Salary\SalaryRuleException;
use App\Livewire\Payments\UiHelpers as NumberHelpers;
use Illuminate\Validation\ValidationException;

trait UiHelpers
{
    use NumberHelpers;

    /** Runs a service call and maps its errors to the form; true when it went through. */
    protected function attempt(callable $work): bool
    {
        $this->resetErrorBag();
        try {
            $work();
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return false;
        } catch (SalaryRuleException $e) {
            $this->addError('form', $this->ruleText($e));

            return false;
        }

        return true;
    }
}
