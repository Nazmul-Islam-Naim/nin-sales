<?php

namespace App\Domain\Accounts;

class AccountBalanceSourceRegistry
{
    /** @var AccountBalanceSource[] */
    private array $sources = [];

    public function register(AccountBalanceSource $s): void
    {
        $this->sources[] = $s;
    }

    /** @return AccountBalanceSource[] */
    public function all(): array
    {
        return $this->sources;
    }
}
