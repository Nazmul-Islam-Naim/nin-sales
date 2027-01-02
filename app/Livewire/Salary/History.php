<?php

namespace App\Livewire\Salary;

// spec: 022-staff-and-salary (I4)

use App\Domain\Salary\SalaryQuery;
use App\Domain\Salary\SalaryService;
use App\Models\SalaryPayment;
use App\Models\Staff;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class History extends Component
{
    use UiHelpers;

    #[Locked]
    public int $staffId = 0;

    /** 0 = reverse dialog closed */
    #[Locked]
    public int $reverseId = 0;

    public string $reason = '';

    public function mount(string $staff): void
    {
        $this->authorize('salary.view');
        $this->staffId = Staff::findOrFail($staff)->id;
    }

    public function openReverse(int $id): void
    {
        $this->authorize('salary.pay');
        $this->closeDialog();
        $this->reverseId = SalaryPayment::where('staff_id', $this->staffId)->findOrFail($id)->id;
    }

    public function closeDialog(): void
    {
        $this->reset('reverseId', 'reason');
        $this->resetErrorBag();
    }

    public function confirmReverse(SalaryService $svc): void
    {
        $this->authorize('salary.pay');
        if ($this->reverseId === 0) { // double click after success
            return;
        }
        if ($this->attempt(fn () => $svc->reverse(SalaryPayment::findOrFail($this->reverseId), $this->reason, auth()->user()))) {
            $this->closeDialog();
            $this->dispatch('toast', type: 'ok', message: __('salary.toast.reversed'));
        }
    }

    public function render(SalaryQuery $query): View
    {
        $this->authorize('salary.view');
        $u = auth()->user();
        $staff = Staff::findOrFail($this->staffId);

        return view('livewire.salary.history', [
            'staff' => $staff,
            'months' => $query->history($staff, $u),
            'reversing' => $this->reverseId ? SalaryPayment::find($this->reverseId) : null,
            'canManage' => $u->can('salary.manage'),
            'canPay' => $u->can('salary.pay'),
        ])->extends('layouts.app')->layoutData(['title' => $staff->name]);
    }
}
