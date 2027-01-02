<?php

namespace App\Livewire\Deliveries;

// spec: 019-delivery-and-trips

use App\Domain\Deliveries\DeliveryRuleException;
use App\Domain\Expenses\ExpenseRuleException;
use Closure;
use Illuminate\Validation\ValidationException;

/** Shared by the delivery and trip screens: number parsing and turning service refusals into messages. */
trait UiHelpers
{
    /** Accept Bangla digits and thousands separators. */
    protected function num(string $v): string
    {
        return str_replace(',', '', strtr(trim($v), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
    }

    /** Runs a service call; a refusal becomes an error ('form' when it has no own field) and false. A 403 passes through. */
    protected function attempt(Closure $work): bool
    {
        $this->resetErrorBag();
        try {
            $work();

            return true;
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError(property_exists($this, $field) ? $field : 'form', $messages[0]);
            }
        } catch (DeliveryRuleException|ExpenseRuleException $e) {
            $this->addError('form', __($e->getMessage(), property_exists($e, 'params') ? $e->params : []));
        }

        return false;
    }
}
