<?php

namespace App\Livewire\Dashboard;

// spec: 028-dashboard (B1)

use App\Domain\Dashboard\DashboardService;
use App\Models\Product;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class Index extends Component
{
    #[Url(except: 'today')]
    public string $period = 'today';

    public function mount(): void
    {
        $this->authorize('dashboard.view');
        $this->updatedPeriod();
    }

    public function updatedPeriod(): void
    {
        $this->period = in_array($this->period, DashboardService::PERIODS, true) ? $this->period : 'today';
    }

    public function refresh(DashboardService $dashboard): void
    {
        $this->authorize('dashboard.view');
        $dashboard->refresh(auth()->user());
    }

    public function render(DashboardService $dashboard): View
    {
        $this->authorize('dashboard.view');
        $stamp = $dashboard->stamp(auth()->user());
        $actions = [
            'order' => ['/orders/create', 'doc', ['invoice.create']], 'pos' => ['/pos', 'cart', ['pos.use', 'invoice.create']],
            'payment' => ['/payments/create', 'cash', ['payment.create']], 'expense' => ['/expenses/create', 'card', ['expense.create']],
        ];

        return view('livewire.dashboard.index', [
            'sections' => $dashboard->sections(auth()->user()),
            'stamp' => $stamp,
            'readAt' => explode('|', $stamp)[0],
            'actions' => array_filter($actions, fn (array $a) => Gate::check($a[2])),
            'noProducts' => Gate::allows('product.update') && ! Product::exists(),
        ])->extends('layouts.app')->layoutData(['title' => __('common.dashboard_title')]);
    }
}
