<?php

namespace App\Livewire\Payments;

// contract: 013-payment-collection v1

use Illuminate\Validation\ValidationException;

/** Number parsing and service-error mapping for the payment screens. */
trait UiHelpers
{
    /** Accept Bangla digits and thousands separators. */
    protected function num(string $v): string
    {
        return str_replace(',', '', strtr(trim($v), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
    }

    protected function isAmount(string $v): bool
    {
        return (bool) preg_match('/^\d+(\.\d{1,2})?$/', $v);
    }

    /** Lang key (+ optional params on the exception) to text. */
    protected function ruleText(\Throwable $e): string
    {
        $params = property_exists($e, 'params') ? (array) $e->params : [];

        return __($e->getMessage(), $params);
    }

    /** Put a service ValidationException into the error bag; contract field names become component fields. */
    protected function addServiceErrors(ValidationException $e): void
    {
        $map = ['retailer_id' => 'retailerId', 'amount' => 'amount', 'account_id' => 'accountId', 'paid_on' => 'date', 'note' => 'note', 'reference' => 'reference'];
        foreach ($e->errors() as $key => $msgs) {
            $this->addError($map[$key] ?? 'form', $this->ruleText(new \RuntimeException((string) $msgs[0])));
        }
    }
}
