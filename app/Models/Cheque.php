<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// spec: 033-mobile-banking-and-cheques
/** Written only by ChequeService. Money moves only through the payment made when it clears. */
class Cheque extends Model
{
    public const DIRECTIONS = ['received', 'issued'];

    public const STATES = ['pending', 'due', 'cleared', 'bounced', 'cancelled'];

    protected $fillable = [
        'direction', 'retailer_id', 'supplier_id', 'amount', 'cheque_no', 'bank_name', 'cheque_date', 'account_id', 'status', 'cleared_on',
        'payment_id', 'supplier_payment_id', 'reason', 'decided_by', 'decided_at', 'note', 'created_by', 'idempotency_token',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'cheque_date' => 'date', 'cleared_on' => 'date', 'decided_at' => 'datetime'];
    }

    public function isReceived(): bool
    {
        return $this->direction === 'received';
    }

    /** Still waiting although its date has come. */
    public function isDue(): bool
    {
        return $this->status === 'pending' && $this->cheque_date->lte(today());
    }

    public function partyName(): string
    {
        return (string) ($this->isReceived() ? $this->retailer?->shop_name : $this->supplier?->name);
    }

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class)->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function supplierPayment(): BelongsTo
    {
        return $this->belongsTo(SupplierPayment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
