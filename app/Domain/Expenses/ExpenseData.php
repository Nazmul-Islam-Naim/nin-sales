<?php

namespace App\Domain\Expenses;

/** Raw form values; ExpenseService validates them. $token makes a repeated submit return the first expense. */
final readonly class ExpenseData
{
    public function __construct(
        public int $categoryId,
        public int $accountId,
        public string $amount,
        public string $date,
        public ?string $note = null,
        public ?string $token = null,
    ) {}
}
