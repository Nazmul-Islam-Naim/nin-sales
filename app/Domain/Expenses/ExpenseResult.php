<?php

namespace App\Domain\Expenses;

use App\Models\Expense;

final readonly class ExpenseResult
{
    public function __construct(public Expense $expense, public bool $lowBalance, public bool $oldDate) {}
}
