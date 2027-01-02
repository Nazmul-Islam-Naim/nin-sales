<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// spec: 032-due-reminders
class DueReminder extends Model
{
    public const STATES = ['opened', 'sent', 'failed', 'unknown', 'sending'];

    protected $fillable = ['retailer_id', 'channel', 'phone', 'message', 'due_amount', 'parts', 'status', 'response', 'sent_by'];

    protected function casts(): array
    {
        return ['due_amount' => 'decimal:2', 'parts' => 'integer'];
    }

    /** A row left at "sending" (the server stopped half way) may or may not have gone out. */
    public function state(): string
    {
        return $this->status === 'sending' && $this->created_at->lt(now()->subMinutes(2)) ? 'unknown' : $this->status;
    }

    public function retailer(): BelongsTo
    {
        return $this->belongsTo(Retailer::class)->withTrashed();
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
