<?php

namespace App\Livewire\Trips;

// spec: 019-delivery-and-trips

use App\Domain\Deliveries\DeliveryViewModel;
use App\Domain\Deliveries\TripService;
use App\Livewire\Deliveries\UiHelpers;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    use UiHelpers;

    #[Locked]
    public int $tripId = 0;

    public bool $adding = false;

    /** @var list<string> delivery ids */
    public array $picked = [];

    public function mount(string $trip, TripService $svc): void
    {
        $this->tripId = $svc->find($trip, auth()->user())->id;
    }

    public function start(TripService $svc): void
    {
        $this->run($svc, fn ($trip, $user) => $svc->start($trip, $user), 'trip_started');
    }

    public function complete(TripService $svc): void
    {
        $this->run($svc, fn ($trip, $user) => $svc->complete($trip, $user), 'trip_completed');
    }

    public function removeDelivery(int $id, TripService $svc): void
    {
        $this->run($svc, fn ($trip, $user) => $svc->removeDelivery($trip, $id, $user), 'trip_saved');
    }

    public function addPicked(TripService $svc): void
    {
        if ($this->run($svc, fn ($trip, $user) => $svc->addDeliveries($trip, array_map('intval', $this->picked), $user), 'trip_saved')) {
            $this->reset('picked', 'adding');
        }
    }

    private function run(TripService $svc, \Closure $work, string $toast): bool
    {
        $user = auth()->user();
        if (! $this->attempt(fn () => $work($svc->find($this->tripId, $user), $user))) {
            return false;
        }
        $this->dispatch('toast', type: 'ok', message: __('deliveries.toast.'.$toast));

        return true;
    }

    public function render(TripService $svc): View
    {
        $user = auth()->user();
        $trip = $svc->find($this->tripId, $user);
        $plan = $user->can('trip.create') && $trip->status === 'planned';

        return view('livewire.trips.show', [
            'trip' => $trip,
            'rows' => DeliveryViewModel::collect($trip->deliveries),
            'canPlan' => $plan,
            'canRun' => $user->can('delivery.update'),
            'canOpen' => $user->can('delivery.view'),
            'options' => $plan && $this->adding ? DeliveryViewModel::collect($svc->unassigned($user)) : [],
        ])->extends('layouts.app')->layoutData(['title' => __('deliveries.title.trip')]);
    }
}
