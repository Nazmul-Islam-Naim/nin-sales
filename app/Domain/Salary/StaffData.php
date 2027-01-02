<?php

namespace App\Domain\Salary;

/** Raw form values; StaffService validates them. */
final readonly class StaffData
{
    public function __construct(
        public string $name,
        public string $monthlySalary,
        public ?string $phone = null,
        public ?string $designation = null,
        public ?string $joinedOn = null,
        public ?int $userId = null,
        public bool $isActive = true,
    ) {}
}
