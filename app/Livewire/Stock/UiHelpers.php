<?php

namespace App\Livewire\Stock;

// contract: 011-stock v1

use App\Domain\Products\ProductLookup;
use App\Domain\Stock\InsufficientStock;
use App\Livewire\Products\Names;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Shared by counts and damages and the movement filter: product picker, number parsing, error text. */
trait UiHelpers
{
    public string $productId = '';

    public string $productName = '';

    public string $productSearch = '';

    /** Accept Bangla digits and thousands separators. */
    protected function num(string $v): string
    {
        return str_replace(',', '', strtr(trim($v), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
    }

    protected function isQty(string $v): bool
    {
        return (bool) preg_match('/^\d+(\.\d{1,3})?$/', $v);
    }

    public function pickProduct(int $id): void
    {
        $p = Product::query()->select(Product::PUBLIC_COLUMNS)->find($id);
        if (! $p || ! $p->is_active) {
            return;
        }
        $this->productId = (string) $p->id;
        $this->productName = Names::pick($p->name_bn, $p->name_en).' ('.$p->sku.')';
        $this->productSearch = '';
        $this->resetErrorBag('productId');
        $this->afterPick();
    }

    public function clearProduct(): void
    {
        $this->productId = '';
        $this->productName = '';
        $this->afterPick();
    }

    /** Hook for the component (reset page, reload lots). */
    protected function afterPick(): void {}

    protected function productResults(): Collection
    {
        $t = trim($this->productSearch);

        return $t === '' ? collect() : app(ProductLookup::class)->search($t, 8);
    }

    /** Lang key (+ params) of a rule exception to text. InsufficientStock carries product and short instead of params. */
    protected function ruleText(\Throwable $e): string
    {
        if ($e instanceof InsufficientStock) {
            return __($e->getMessage(), ['product' => Names::pick($e->product->name_bn, $e->product->name_en), 'short' => Fmt::qty($e->short)]);
        }
        $params = property_exists($e, 'params') ? (array) $e->params : (method_exists($e, 'getParams') ? (array) $e->getParams() : []);

        return __($e->getMessage(), $params);
    }

    /** Service ValidationException into the error bag; `$map` renames contract fields to component fields. */
    protected function addServiceErrors(ValidationException $e, array $map): void
    {
        foreach ($e->errors() as $key => $msgs) {
            $this->addError($map[$key] ?? 'form', __((string) $msgs[0]));
        }
    }
}
