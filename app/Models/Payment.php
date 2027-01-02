<?php

namespace App\Models;

use App\Models\Concerns\InsertOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Insert-only. The one allowed change is markReversed(), called by PaymentService. No edit, no delete. */
class Payment extends Model
{
    use InsertOnly;

    protected $fillable = [
        'payment_no', 'retailer_id', 'invoice_id', 'amount', 'account_id', 'paid_on', 'status',
        'note', 'reference', 'created_by', 'idempotency_token',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_on' => 'date', 'reversed_at' => 'datetime'];
    }

    /** The only update path: active to reversed, touching exactly the three reversal columns (plus the status flag). */
    public function markReversed(string $reason, int $by): void
    {
        $n = $this->newQuery()->toBase()->where('id', $this->id)->where('status', 'active')
            ->update(['status' => 'reversed', 'reverse_reason' => $reason, 'reversed_by' => $by, 'reversed_at' => now(), 'updated_at' => now()]);
        if ($n !== 1) {
            throw new LogicException('payment is not active');
        }
        $this->refresh();
    }

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class)->withTrashed();
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }
}
