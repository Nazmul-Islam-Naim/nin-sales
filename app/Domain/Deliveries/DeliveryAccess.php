<?php

namespace App\Domain\Deliveries;

use App\Models\Delivery;
use App\Models\DeliveryTrip;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Who sees which delivery. A user who may not see invoices (the Delivery role by default, whatever its name is) is
 * restricted: only deliveries and trips where they are the driver, and never any money.
 */
class DeliveryAccess
{
    public function restricted(User $by): bool
    {
        return ! Gate::forUser($by)->allows('invoice.view');
    }

    /** @param Builder<Delivery> $q */
    public function scopeDeliveries(Builder $q, User $by): Builder
    {
        return $q->when($this->restricted($by), fn ($w) => $w->whereIn('trip_id', DeliveryTrip::where('driver_user_id', $by->id)->select('id')));
    }

    /** @param Builder<DeliveryTrip> $q */
    public function scopeTrips(Builder $q, User $by): Builder
    {
        return $q->when($this->restricted($by), fn ($w) => $w->where('driver_user_id', $by->id));
    }

    public function assertSees(Delivery $d, User $by): void
    {
        if ($this->restricted($by) && ! ($d->trip_id && DeliveryTrip::whereKey($d->trip_id)->where('driver_user_id', $by->id)->exists())) {
            throw new AuthorizationException;
        }
    }

    public function assertSeesTrip(DeliveryTrip $t, User $by): void
    {
        if ($this->restricted($by) && $t->driver_user_id !== $by->id) {
            throw new AuthorizationException;
        }
    }

    /** Office work (create, edit details, expense) is never for a restricted user. */
    public function assertOffice(User $by): void
    {
        if ($this->restricted($by)) {
            throw new AuthorizationException;
        }
    }
}
