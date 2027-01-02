<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Written only by DeliveryService and TripService. One per invoice; cancelled at most, never deleted. */
class Delivery extends Model
{
    protected $fillable = ['invoice_id', 'method', 'trip_id', 'courier_name', 'tracking_no', 'courier_fee', 'status', 'cancel_reason', 'delivered_at', 'note'];

    protected function casts(): array
    {
        return ['courier_fee' => 'decimal:2', 'delivered_at' => 'datetime'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(DeliveryTrip::class, 'trip_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(DeliveryStatusLog::class)->orderBy('id');
    }
}
