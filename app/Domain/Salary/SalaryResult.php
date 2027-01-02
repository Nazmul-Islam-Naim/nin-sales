<?php

namespace App\Domain\Salary;

use App\Models\SalaryPayment;

final readonly class SalaryResult
{
    public function __construct(public SalaryPayment $payment, public bool $lowBalance, public bool $secondSalaryThisMonth) {}
}
