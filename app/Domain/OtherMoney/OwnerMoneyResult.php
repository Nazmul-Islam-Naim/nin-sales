<?php

namespace App\Domain\OtherMoney;

use App\Models\OwnerTransaction;

final readonly class OwnerMoneyResult
{
    public function __construct(public OwnerTransaction $transaction, public bool $lowBalance) {}
}
