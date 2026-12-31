<?php

namespace App\Domain\Expenses;

/** Set by server code only (courier, recurring expense), never by the form. */
final readonly class ExpenseLink
{
    public function __construct(public ?int $deliveryId = null, public ?int $recurringExpenseId = null) {}
}
