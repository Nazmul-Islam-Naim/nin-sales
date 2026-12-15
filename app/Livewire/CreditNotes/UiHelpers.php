<?php

namespace App\Livewire\CreditNotes;

// contract: 014-retailer-return-credit-note v1

use Illuminate\Validation\ValidationException;

/** Number parsing and service-error mapping for the credit note screens. */
trait UiHelpers
{
    /** Accept Bangla digits and thousands separators. */
    protected function num(string $v): string
    {
        return str_replace(',', '', strtr(trim($v), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
    }

    protected function isQty(string $v): bool
    {
        return (bool) preg_match('/^\d+(\.\d{1,3})?$/', $v);
    }

    /** CreditNoteRuleException has ->key; other exceptions carry the lang key as message. */
    protected function ruleText(\Throwable $e): string
    {
        $params = property_exists($e, 'params') ? (array) $e->params : [];

        return __(property_exists($e, 'key') ? $e->key : $e->getMessage(), $params);
    }

    protected function addServiceErrors(ValidationException $e): void
    {
        $map = ['reason' => 'reason', 'date' => 'date', 'invoice_id' => 'form'];
        foreach ($e->errors() as $key => $msgs) {
            $this->addError($map[$key] ?? 'form', __((string) $msgs[0]));
        }
    }
}
