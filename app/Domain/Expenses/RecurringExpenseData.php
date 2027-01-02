<?php

namespace App\Domain\Expenses;

/** Raw form values; RecurringExpenseService validates them. */
final readonly class RecurringExpenseData
{
    public function __construct(
        public string $title,
        public int $categoryId,
        public int $accountId,
        public string $amount,
        public int $dayOfMonth,
    ) {}
}
