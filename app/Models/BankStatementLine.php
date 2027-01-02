<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// spec: 034-bank-reconciliation
/** What the bank wrote. Never edited; goes away only with its statement. */
class BankStatementLine extends Model
{
    protected $fillable = ['bank_statement_id', 'account_id', 'line_date', 'description', 'reference', 'amount_in', 'amount_out', 'balance', 'position', 'fingerprint'];

    protected function casts(): array
    {
        return ['line_date' => 'date', 'amount_in' => 'decimal:2', 'amount_out' => 'decimal:2', 'balance' => 'decimal:2'];
    }

    public function isIn(): bool
    {
        return bccomp($this->amount_in, '0', 2) > 0;
    }

    public function amount(): string
    {
        return $this->isIn() ? $this->amount_in : $this->amount_out;
    }

    public function matches(): HasMany
    {
        return $this->hasMany(BankMatch::class);
    }
}
