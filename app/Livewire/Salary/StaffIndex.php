<?php

namespace App\Livewire\Salary;

// spec: 022-staff-and-salary (I1)

use App\Domain\Salary\StaffService;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class StaffIndex extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    /** '' | active | inactive */
    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('salary.view');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(StaffService $svc): View
    {
        $this->authorize('salary.view');
        $u = auth()->user();

        return view('livewire.salary.staff-index', [
            'staff' => $svc->search(['q' => $this->search, 'status' => $this->status], $u),
            'canManage' => $u->can('salary.manage'),
            'canPay' => $u->can('salary.pay'),
        ])->extends('layouts.app')->layoutData(['title' => __('salary.title.index')]);
    }
}
