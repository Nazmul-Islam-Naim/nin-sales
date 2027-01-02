<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// spec: 031-credit-approval
/** Written only by CreditApprovalService. The figures are never edited: new figures make a new request. */
class CreditApproval extends Model
{
    public const STATES = ['pending', 'approved', 'used', 'rejected', 'expired', 'cancelled'];

    protected $fillable = [
        'retailer_id', 'requested_by', 'total', 'credit_amount', 'due_before', 'credit_limit', 'due_after', 'note', 'status', 'valid_on',
        'decided_by', 'decided_at', 'decision_note', 'invoice_id',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2', 'credit_amount' => 'decimal:2', 'due_before' => 'decimal:2', 'credit_limit' => 'decimal:2', 'due_after' => 'decimal:2',
            'valid_on' => 'date', 'decided_at' => 'datetime',
        ];
    }

    /** One of STATES: a pending or approved request ends with its day. */
    public function state(): string
    {
        return in_array($this->status, ['pending', 'approved'], true) && $this->valid_on->lt(today()) ? 'expired' : $this->status;
    }

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class)->withTrashed();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
