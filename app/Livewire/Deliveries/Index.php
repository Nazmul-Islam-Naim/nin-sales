<?php

namespace App\Livewire\Deliveries;

// spec: 019-delivery-and-trips

use App\Domain\Deliveries\DeliveryAccess;
use App\Domain\Deliveries\DeliveryService;
use App\Domain\Deliveries\DeliveryViewModel;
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
    public string $method = '';

    #[Url(except: '')]
    public string $trip = '';

    #[Url(except: '')]
    public string $dateFrom = '';

    #[Url(except: '')]
    public string $dateTo = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(DeliveryService $svc, DeliveryAccess $access): View
    {
        $this->authorize('delivery.view');
        $user = auth()->user();
        $page = $svc->search([
            'q' => $this->q, 'status' => $this->status, 'method' => $this->method, 'trip_id' => ctype_digit($this->trip) ? (int) $this->trip : null,
            'from' => $this->dateFrom, 'to' => $this->dateTo,
        ], $user);

        return view('livewire.deliveries.index', [
            'page' => $page,
            'rows' => DeliveryViewModel::collect($page->getCollection()),
            'restricted' => $access->restricted($user),
            'canCreate' => $user->can('delivery.update') && ! $access->restricted($user),
            'canTrip' => $user->can('trip.view'),
            'filtered' => $this->q.$this->status.$this->method.$this->trip.$this->dateFrom.$this->dateTo !== '',
        ])->extends('layouts.app')->layoutData(['title' => __('deliveries.title.index')]);
    }
}
