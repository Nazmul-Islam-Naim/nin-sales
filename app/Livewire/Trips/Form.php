<?php

namespace App\Livewire\Trips;

// spec: 019-delivery-and-trips

use App\Domain\Deliveries\DeliveryViewModel;
use App\Domain\Deliveries\TripData;
use App\Domain\Deliveries\TripService;
use App\Livewire\Deliveries\UiHelpers;
use Illuminate\View\View;
use Livewire\Component;

class Form extends Component
{
    use UiHelpers;

    public string $date = '';

    public string $driverUserId = '';

    public string $driverName = '';

    public string $vehicleName = '';

    public string $vehicleNo = '';

    public string $note = '';

    /** @var list<string> delivery ids */
    public array $picked = [];

    public function mount(): void
    {
        $this->authorize('trip.create');
        $this->date = now()->toDateString();
    }

    public function updated(string $name): void
    {
        $this->resetErrorBag([$name, 'form']);
        if ($name === 'driverUserId') {
            $this->resetErrorBag('driverName');
        }
    }

    public function save(TripService $svc): void
    {
        $this->authorize('trip.create');
        $trip = null;
        $data = new TripData($this->date, ctype_digit($this->driverUserId) ? (int) $this->driverUserId : null, $this->driverName, $this->vehicleName, $this->vehicleNo, $this->note);
        if ($this->attempt(function () use ($svc, $data, &$trip) {
            $trip = $svc->create($data, array_map('intval', $this->picked), auth()->user());
        })) {
            $this->redirectRoute('trips.show', $trip->trip_no);
        }
    }

    public function render(TripService $svc): View
    {
        $this->authorize('trip.create');

        return view('livewire.trips.form', [
            'drivers' => $svc->drivers(),
            'options' => DeliveryViewModel::collect($svc->unassigned(auth()->user())),
        ])->extends('layouts.app')->layoutData(['title' => __('deliveries.title.trip_create')]);
    }
}
