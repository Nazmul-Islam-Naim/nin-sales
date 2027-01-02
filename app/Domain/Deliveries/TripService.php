<?php

namespace App\Domain\Deliveries;

use App\Domain\Invoices\NumberAllocator;
use App\Models\Delivery;
use App\Models\DeliveryTrip;
use App\Models\User;
use App\Support\Numeric;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** A trip is one vehicle and driver with several own-method deliveries: planned, then on the way, then completed. */
class TripService
{
    public const STATUSES = ['planned', 'on_the_way', 'completed'];

    public function __construct(private DeliveryAccess $access, private DeliveryService $deliveries) {}

    /** @param list<int> $deliveryIds added in the same transaction: all or nothing */
    public function create(TripData $d, array $deliveryIds, User $by): DeliveryTrip
    {
        Gate::forUser($by)->authorize('trip.create');
        $values = $this->validated($d);

        return DB::transaction(function () use ($values, $deliveryIds, $by) {
            $trip = DeliveryTrip::create($values + [
                'trip_no' => sprintf('TRIP-%06d', NumberAllocator::next('trip')), 'status' => 'planned', 'created_by' => $by->id,
            ]);
            $this->attach($trip, $deliveryIds);

            return $trip;
        });
    }

    /** @param list<int> $deliveryIds */
    public function addDeliveries(DeliveryTrip $trip, array $deliveryIds, User $by): void
    {
        Gate::forUser($by)->authorize('trip.create');
        $this->locked($trip, 'planned', fn (DeliveryTrip $fresh) => $this->attach($fresh, $deliveryIds));
    }

    public function removeDelivery(DeliveryTrip $trip, int $deliveryId, User $by): void
    {
        Gate::forUser($by)->authorize('trip.create');
        $this->locked($trip, 'planned', fn (DeliveryTrip $fresh) => Delivery::where('trip_id', $fresh->id)->lockForUpdate()->findOrFail($deliveryId)->update(['trip_id' => null]));
    }

    public function start(DeliveryTrip $trip, User $by): void
    {
        $this->authorizeRun($trip, $by);
        $this->locked($trip, 'planned', function (DeliveryTrip $fresh) use ($by) {
            $open = $this->lockedDeliveries($fresh)->where('status', '!=', 'cancelled');
            if ($open->isEmpty()) {
                throw new DeliveryRuleException('deliveries.errors.trip_empty');
            }
            if ($open->contains('status', 'pending')) {
                throw new DeliveryRuleException('deliveries.errors.not_packed', ['count' => Numeric::format($open->where('status', 'pending')->count())]);
            }
            foreach ($open->where('status', 'packed') as $delivery) {
                $this->deliveries->apply($delivery, 'on_the_way', $by);
            }
            $fresh->update(['status' => 'on_the_way']);
        });
    }

    public function complete(DeliveryTrip $trip, User $by): void
    {
        $this->authorizeRun($trip, $by);
        $this->locked($trip, 'on_the_way', function (DeliveryTrip $fresh) {
            $open = $this->lockedDeliveries($fresh)->whereNotIn('status', ['delivered', 'cancelled'])->count();
            if ($open > 0) {
                throw new DeliveryRuleException('deliveries.errors.not_finished', ['count' => Numeric::format($open)]);
            }
            $fresh->update(['status' => 'completed']);
        });
    }

    /** filters: q (trip no, driver or vehicle), status, from, to (inclusive). */
    public function search(array $filters, User $by, int $perPage = 25): LengthAwarePaginator
    {
        Gate::forUser($by)->authorize('trip.view');
        $q = trim((string) ($filters['q'] ?? ''));

        return $this->access->scopeTrips(DeliveryTrip::with('driver:id,name')->withCount('deliveries'), $by)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('trip_no', 'like', "%$q%")->orWhere('driver_name', 'like', "%$q%")
                ->orWhere('vehicle_name', 'like', "%$q%")->orWhere('vehicle_no', 'like', "%$q%")->orWhereHas('driver', fn ($u) => $u->where('name', 'like', "%$q%"))))
            ->when(in_array($filters['status'] ?? '', self::STATUSES, true), fn ($w) => $w->where('status', $filters['status']))
            ->when(! empty($filters['from']), fn ($w) => $w->whereDate('trip_date', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($w) => $w->whereDate('trip_date', '<=', $filters['to']))
            ->orderByDesc('trip_date')->orderByDesc('id')->paginate($perPage);
    }

    /** 404 for an unknown trip, 403 for another driver's trip. */
    public function find(int|string $idOrNo, User $by): DeliveryTrip
    {
        Gate::forUser($by)->authorize('trip.view');
        $column = str_starts_with((string) $idOrNo, 'TRIP-') ? 'trip_no' : 'id';
        abort_if($column === 'id' && ! ctype_digit((string) $idOrNo), 404);
        $trip = DeliveryTrip::with(['driver:id,name', 'deliveries'])->where($column, $idOrNo)->firstOrFail();
        $this->access->assertSeesTrip($trip, $by);

        return $trip;
    }

    /** @return Collection<int, Delivery> own-method, open, on no trip: oldest first */
    public function unassigned(User $by): Collection
    {
        Gate::forUser($by)->authorize('trip.create');

        return Delivery::where('method', 'own')->whereNull('trip_id')->whereIn('status', ['pending', 'packed'])->orderBy('id')->limit(200)->get();
    }

    /** @return Collection<int, string> id => name of active users who may open deliveries */
    public function drivers(): Collection
    {
        return User::where('is_active', true)->whereHas('roles', fn ($r) => $r->whereHas('permissions', fn ($p) => $p->where('key', 'delivery.view')))->orderBy('name')->pluck('name', 'id');
    }

    private function authorizeRun(DeliveryTrip $trip, User $by): void
    {
        Gate::forUser($by)->authorize('trip.view');
        Gate::forUser($by)->authorize('delivery.update');
        $this->access->assertSeesTrip($trip, $by);
    }

    private function locked(DeliveryTrip $trip, string $mustBe, Closure $work): void
    {
        DB::transaction(function () use ($trip, $mustBe, $work) {
            $fresh = DeliveryTrip::lockForUpdate()->findOrFail($trip->id);
            if ($fresh->status !== $mustBe) {
                throw new DeliveryRuleException('deliveries.errors.trip_not_'.$mustBe);
            }
            $work($fresh);
        });
    }

    /** @return Collection<int, Delivery> */
    private function lockedDeliveries(DeliveryTrip $trip): Collection
    {
        return Delivery::where('trip_id', $trip->id)->orderBy('id')->lockForUpdate()->get();
    }

    /** @param list<int> $ids */
    private function attach(DeliveryTrip $trip, array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $rows = Delivery::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        $ok = $rows->filter(fn (Delivery $d) => $d->method === 'own' && $d->trip_id === null && in_array($d->status, ['pending', 'packed'], true));
        if ($ok->count() !== count($ids)) {
            throw new DeliveryRuleException('deliveries.errors.cannot_join');
        }
        $ok->each(fn (Delivery $d) => $d->update(['trip_id' => $trip->id]));
    }

    /** @return array<string, mixed> */
    private function validated(TripData $d): array
    {
        $text = fn (?string $v) => ($v = trim((string) $v)) === '' ? null : $v;
        $values = [
            'trip_date' => trim($d->date), 'driver_user_id' => $d->driverUserId, 'driver_name' => $d->driverUserId ? null : $text($d->driverName),
            'vehicle_name' => $text($d->vehicleName), 'vehicle_no' => $text($d->vehicleNo), 'note' => $text($d->note),
        ];
        $err = [];
        if (Validator::make(['date' => $values['trip_date']], ['date' => 'required|date_format:Y-m-d'])->fails()) {
            $err['date'] = __('deliveries.errors.date_invalid');
        }
        if ($d->driverUserId && ! $this->drivers()->has($d->driverUserId)) {
            $err['driverUserId'] = __('deliveries.errors.driver_invalid');
        } elseif (! $d->driverUserId && $values['driver_name'] === null) {
            $err['driverName'] = __('deliveries.errors.driver_required');
        }
        foreach (['driver_name' => ['driverName', 100], 'vehicle_name' => ['vehicleName', 60], 'vehicle_no' => ['vehicleNo', 30], 'note' => ['note', 255]] as $column => [$field, $max]) {
            if (mb_strlen((string) $values[$column]) > $max) {
                $err[$field] = __('deliveries.errors.too_long', ['max' => Numeric::format($max)]);
            }
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return $values;
    }
}
