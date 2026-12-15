<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Written only by TransferService: created, then at most voided. Never edited or deleted. */
class AccountTransfer extends Model
{
    protected $fillable = ['transfer_no', 'from_account_id', 'to_account_id', 'amount', 'transfer_date', 'status', 'void_reason', 'voided_by', 'voided_at', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'transfer_date' => 'date', 'voided_at' => 'datetime'];
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'from_account_id')->withTrashed();
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'to_account_id')->withTrashed();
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
