<?php

namespace App\Domain\Suppliers;

class SupplierBalanceSourceRegistry
{
    /** @var SupplierBalanceSource[] */
    private array $sources = [];

    public function register(SupplierBalanceSource $s): void
    {
        $this->sources[] = $s;
    }

    /** @return SupplierBalanceSource[] */
    public function all(): array
    {
        return $this->sources;
    }
}
