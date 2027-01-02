<?php

namespace App\Livewire\Invoices;

// contract: 012-order-and-invoice v1

use Illuminate\Validation\ValidationException;

/** Number parsing and service-error mapping for the invoice screens. */
trait UiHelpers
{
    /** Accept Bangla digits and thousands separators. */
    protected function num(string $v): string
    {
        return str_replace(',', '', strtr(trim($v), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
    }

    protected function isAmount(string $v, int $scale = 2): bool
    {
        return (bool) preg_match('/^\d+(\.\d{1,'.$scale.'})?$/', $v);
    }

    /** Lang key (+ optional params on the exception) to text. */
    protected function ruleText(\Throwable $e): string
    {
        $params = property_exists($e, 'params') ? (array) $e->params : (method_exists($e, 'getParams') ? (array) $e->getParams() : []);

        return __($e->getMessage(), $params);
    }

    /** Put a service ValidationException into the error bag; contract field names become component fields. */
    protected function addServiceErrors(ValidationException $e): void
    {
        $map = ['retailer_id' => 'retailerId', 'discount_value' => 'discountValue', 'paid_amount' => 'paidNow', 'account_id' => 'accountId', 'date' => 'date', 'valid_until' => 'validUntil', 'items' => 'items'];
        foreach ($e->errors() as $key => $msgs) {
            $to = $map[$key] ?? (preg_match('/^items\.(\d+)\.(\w+)$/', $key, $m)
                ? 'rows.'.$m[1].'.'.(['product_unit_id' => 'unit_id', 'discount_amount' => 'discount'][$m[2]] ?? $m[2])
                : 'form');
            $this->addError($to, $this->ruleText(new \RuntimeException((string) $msgs[0])));
        }
    }
}
