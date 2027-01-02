<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Written only by SalaryService: created, then at most reversed. Never edited or deleted. */
class SalaryPayment extends Model
{
    protected $fillable = ['entry_no', 'staff_id', 'type', 'for_month', 'amount', 'account_id', 'paid_on', 'status', 'note', 'created_by', 'reversed_by', 'reversed_at', 'reverse_reason', 'idempotency_token'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_on' => 'date', 'reversed_at' => 'datetime'];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class)->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }

    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }
}
