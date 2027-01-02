<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Written only by TripService. */
class DeliveryTrip extends Model
{
    protected $fillable = ['trip_no', 'trip_date', 'driver_user_id', 'driver_name', 'vehicle_name', 'vehicle_no', 'status', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['trip_date' => 'date'];
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class, 'trip_id')->orderBy('id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_user_id');
    }

    /** The login user's name, or the typed name of a driver without a login. */
    public function driverLabel(): string
    {
        return (string) ($this->driver->name ?? $this->driver_name);
    }
}
