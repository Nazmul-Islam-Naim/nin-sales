<?php

namespace App\Domain\Retailers;

class BalanceSourceRegistry
{
    /** @var BalanceSource[] */
    private array $sources = [];

    public function register(BalanceSource $s): void
    {
        $this->sources[] = $s;
    }

    /** @return BalanceSource[] */
    public function all(): array
    {
        return $this->sources;
    }
}
