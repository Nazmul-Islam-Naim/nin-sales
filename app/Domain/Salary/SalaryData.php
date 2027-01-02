<?php

namespace App\Domain\Salary;

/** Raw form values; SalaryService validates them. $accountId is null only for a deduction. */
final readonly class SalaryData
{
    public function __construct(
        public int $staffId,
        public string $type,
        public string $month,
        public string $amount,
        public ?int $accountId,
        public string $paidOn,
        public ?string $note = null,
        public ?string $token = null,
    ) {}
}
