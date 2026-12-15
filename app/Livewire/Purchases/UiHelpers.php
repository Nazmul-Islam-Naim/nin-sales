<?php

namespace App\Livewire\Purchases;

// contract: 010-purchase-and-supplier-payment v1

use App\Domain\Suppliers\SupplierService;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Shared by the purchase form and the supplier payment form: number parsing, supplier picker, error mapping. */
trait UiHelpers
{
    public string $supplierId = '';

    public string $supplierName = '';

    public string $supplierSearch = '';

    /** Accept Bangla digits and thousands separators. */
    protected function num(string $v): string
    {
        return str_replace(',', '', strtr(trim($v), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
    }

    protected function isAmount(string $v, int $scale = 2): bool
    {
        return (bool) preg_match('/^\d+(\.\d{1,'.$scale.'})?$/', $v);
    }

    public function pickSupplier(int $id): void
    {
        $s = app(SupplierService::class)->find($id);
        if (! $s->is_active) {
            return;
        }
        $this->supplierId = (string) $s->id;
        $this->supplierName = $s->name.' ('.$s->code.')';
        $this->supplierSearch = '';
        $this->resetErrorBag('supplierId');
    }

    public function clearSupplier(): void
    {
        $this->supplierId = '';
        $this->supplierName = '';
    }

    protected function supplierResults(): Collection
    {
        $t = trim($this->supplierSearch);

        return $t === '' ? collect() : app(SupplierService::class)->picker($t, 8);
    }

    /** Lang key (+ optional params on the exception) to text. */
    protected function ruleText(\Throwable $e): string
    {
        $params = property_exists($e, 'params') ? (array) $e->params : (method_exists($e, 'getParams') ? (array) $e->getParams() : []);

        return __($e->getMessage(), $params);
    }

    /** Put a service ValidationException into the error bag; `$map` renames contract fields to component fields. */
    protected function addServiceErrors(ValidationException $e, array $map): void
    {
        foreach ($e->errors() as $key => $msgs) {
            $to = $map[$key] ?? (preg_match('/^items\.(\d+)\.(\w+)$/', $key, $m)
                ? 'rows.'.$m[1].'.'.(['product_unit_id' => 'unit_id', 'expiry_date' => 'expiry'][$m[2]] ?? $m[2])
                : 'form');
            $this->addError($to, $this->ruleText(new \RuntimeException((string) $msgs[0])));
        }
    }
}
