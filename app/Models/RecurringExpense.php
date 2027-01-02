<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Written only by RecurringExpenseService. Deactivated, never deleted: past expenses point to it. */
class RecurringExpense extends Model
{
    protected $fillable = ['title', 'expense_category_id', 'account_id', 'amount', 'day_of_month', 'last_paid_month', 'is_active'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'day_of_month' => 'integer', 'is_active' => 'boolean'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }
}
