<?php

namespace App\Domain\OtherMoney;

use App\Models\OtherIncome;

/** The only query here that profit may use. Owner money is never part of it. */
class IncomeQuery
{
    public function total(string $from, string $to): string
    {
        return $this->filteredTotal(['from' => $from, 'to' => $to]);
    }

    /** Same filters as OtherIncomeService::search(), active rows only. */
    public function filteredTotal(array $filters): string
    {
        return bcadd((string) OtherIncome::filtered($filters)->where('status', 'active')->sum('amount'), '0', 2);
    }
}
