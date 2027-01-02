<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// spec: 034-bank-reconciliation
/** Ties one account entry to one bank line. Touches neither. */
class BankMatch extends Model
{
    protected $fillable = ['bank_statement_line_id', 'account_id', 'source_type', 'source_id', 'amount', 'matched_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function key(): string
    {
        return $this->source_type.':'.$this->source_id;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_by');
    }
}
