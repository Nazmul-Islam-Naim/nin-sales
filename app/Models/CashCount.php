<?php

namespace App\Models;

use App\Models\Concerns\InsertOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Insert-only: a record of one drawer count. It never changes a balance. */
class CashCount extends Model
{
    use InsertOnly;

    public const UPDATED_AT = null;

    protected $fillable = ['account_id', 'count_date', 'system_balance', 'counted_balance', 'difference', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['count_date' => 'date', 'system_balance' => 'decimal:2', 'counted_balance' => 'decimal:2', 'difference' => 'decimal:2'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
