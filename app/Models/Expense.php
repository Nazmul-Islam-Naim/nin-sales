<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Written only by ExpenseService: created, then at most voided. Never edited or deleted. */
class Expense extends Model
{
    protected $fillable = ['expense_no', 'expense_category_id', 'account_id', 'amount', 'expense_date', 'receipt_path', 'recurring_expense_id', 'delivery_id', 'note', 'status', 'void_reason', 'voided_by', 'voided_at', 'created_by', 'idempotency_token'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'expense_date' => 'date', 'voided_at' => 'datetime'];
    }

    /**
     * The one filter set of the list and its total: category_id, account_id, from, to, status (active|void), with_receipt.
     *
     * @param  array<string, mixed>  $f
     */
    public function scopeFiltered(Builder $query, array $f): void
    {
        $query->when(! empty($f['category_id']), fn ($q) => $q->where('expense_category_id', $f['category_id']))
            ->when(! empty($f['account_id']), fn ($q) => $q->where('account_id', $f['account_id']))
            ->when(! empty($f['from']), fn ($q) => $q->whereDate('expense_date', '>=', $f['from']))
            ->when(! empty($f['to']), fn ($q) => $q->whereDate('expense_date', '<=', $f['to']))
            ->when(in_array($f['status'] ?? '', ['active', 'void'], true), fn ($q) => $q->where('status', $f['status']))
            ->when(! empty($f['with_receipt']), fn ($q) => $q->whereNotNull('receipt_path'));
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
