<?php

namespace App\Livewire\Dashboard;

// spec: 028-dashboard. One section in its own request: a slow or broken one never holds back the others.

use App\Domain\Dashboard\DashboardService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

#[Lazy]
class Section extends Component
{
    #[Locked]
    public string $name = '';

    #[Locked]
    public string $period = 'today';

    #[Locked]
    public string $stamp = '';

    /** @param array<string, mixed> $params */
    public function placeholder(array $params = []): View
    {
        return view('livewire.dashboard.placeholder', ['name' => $params['name'] ?? '']);
    }

    public function render(DashboardService $dashboard): View
    {
        try {
            $data = $dashboard->load($this->name, $this->period, $this->stamp, auth()->user());
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return view('livewire.dashboard.failed');
        }

        return view('livewire.dashboard.section', ['d' => $data]);
    }
}
