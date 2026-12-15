<?php

namespace App\Models;

use App\Models\Concerns\InsertOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/** Insert-only. The one allowed change is markVoided(), called by CreditNoteService. No edit, no delete. */
class CreditNote extends Model
{
    use InsertOnly;

    protected $fillable = [
        'credit_note_no', 'retailer_id', 'invoice_id', 'note_date', 'subtotal', 'vat_total', 'total', 'status', 'reason', 'created_by', 'idempotency_token',
    ];

    protected function casts(): array
    {
        return ['note_date' => 'date', 'voided_at' => 'datetime', 'subtotal' => 'decimal:2', 'vat_total' => 'decimal:2', 'total' => 'decimal:2'];
    }

    /** The only update path: active to void, touching exactly the void columns (plus the status flag). */
    public function markVoided(string $reason, int $by): void
    {
        $n = $this->newQuery()->toBase()->where('id', $this->id)->where('status', 'active')
            ->update(['status' => 'void', 'void_reason' => $reason, 'voided_by' => $by, 'voided_at' => now(), 'updated_at' => now()]);
        if ($n !== 1) {
            throw new LogicException('credit note is not active');
        }
        $this->refresh();
    }

    public function items(): HasMany
    {
        return $this->hasMany(CreditNoteItem::class)->orderBy('id');
    }

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class)->withTrashed();
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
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
