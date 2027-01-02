<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Written only by OtherIncomeService: created, then at most voided. Never edited or deleted. */
class OtherIncome extends Model
{
    protected $fillable = ['income_no', 'title', 'account_id', 'amount', 'income_date', 'note', 'status', 'void_reason', 'voided_by', 'voided_at', 'created_by', 'idempotency_token'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'income_date' => 'date', 'voided_at' => 'datetime'];
    }

    /**
     * Filters of the list and its totals: account_id, from, to, status (active|void).
     *
     * @param  array<string, mixed>  $f
     */
    public function scopeFiltered(Builder $query, array $f): void
    {
        $query->when(! empty($f['account_id']), fn ($q) => $q->where('account_id', $f['account_id']))
            ->when(! empty($f['from']), fn ($q) => $q->whereDate('income_date', '>=', $f['from']))
            ->when(! empty($f['to']), fn ($q) => $q->whereDate('income_date', '<=', $f['to']))
            ->when(in_array($f['status'] ?? '', ['active', 'void'], true), fn ($q) => $q->where('status', $f['status']));
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
