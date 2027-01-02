<?php

namespace App\Livewire\Trips;

// spec: 019-delivery-and-trips

use App\Domain\Deliveries\TripService;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $q = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $dateFrom = '';

    #[Url(except: '')]
    public string $dateTo = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(TripService $svc): View
    {
        $this->authorize('trip.view');

        return view('livewire.trips.index', [
            'trips' => $svc->search(['q' => $this->q, 'status' => $this->status, 'from' => $this->dateFrom, 'to' => $this->dateTo], auth()->user()),
            'canCreate' => auth()->user()->can('trip.create'),
            'filtered' => $this->q.$this->status.$this->dateFrom.$this->dateTo !== '',
        ])->extends('layouts.app')->layoutData(['title' => __('deliveries.title.trips')]);
    }
}
