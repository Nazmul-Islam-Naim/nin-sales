<?php

namespace App\Livewire\SupplierReturns;

// spec: 018-supplier-return-debit-note

use Illuminate\Validation\ValidationException;

/** Number parsing and service-error mapping for the supplier return screens. */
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

    /** SupplierReturnRuleException has ->key; other exceptions carry the lang key as message. */
    protected function ruleText(\Throwable $e): string
    {
        $params = property_exists($e, 'params') ? (array) $e->params : [];

        return __(property_exists($e, 'key') ? $e->key : $e->getMessage(), $params);
    }

    /** @param list<array{purchase_item_id:int, quantity:string}> $rows the submitted rows, so a row error lands on its own input */
    protected function addServiceErrors(ValidationException $e, array $rows = []): void
    {
        $map = ['reason' => 'reason', 'date' => 'date', 'purchase_id' => 'form'];
        foreach ($e->errors() as $key => $msgs) {
            $row = preg_match('/^items\.(\d+)\./', $key, $m) ? ($rows[(int) $m[1]] ?? null) : null;
            $this->addError($row ? 'qty.'.$row['purchase_item_id'] : ($map[$key] ?? 'form'), __((string) $msgs[0]));
        }
    }
}
