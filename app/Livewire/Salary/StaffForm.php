<?php

namespace App\Livewire\Salary;

// spec: 022-staff-and-salary (I2)

use App\Domain\Salary\StaffData;
use App\Domain\Salary\StaffService;
use App\Models\Staff;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class StaffForm extends Component
{
    use UiHelpers;

    /** 0 while adding */
    #[Locked]
    public int $staffId = 0;

    public string $name = '';

    public string $phone = '';

    public string $designation = '';

    public string $monthlySalary = '';

    public string $joinedOn = '';

    public string $userId = '';

    public bool $isActive = true;

    public function mount(?string $staff = null): void
    {
        $this->authorize('salary.manage');
        if ($staff !== null) {
            $s = Staff::findOrFail($staff);
            $this->staffId = $s->id;
            $this->name = $s->name;
            $this->phone = (string) $s->phone;
            $this->designation = (string) $s->designation;
            $this->monthlySalary = (string) $s->monthly_salary;
            $this->joinedOn = (string) $s->joined_on?->toDateString();
            $this->userId = (string) $s->user_id;
            $this->isActive = $s->is_active;
        }
    }

    public function updated(string $name): void
    {
        $this->resetErrorBag($name);
    }

    public function save(StaffService $svc): void
    {
        $this->authorize('salary.manage');
        $data = new StaffData($this->name, $this->num($this->monthlySalary), $this->num($this->phone), $this->designation, $this->joinedOn, ctype_digit($this->userId) ? (int) $this->userId : null, $this->isActive);
        $done = $this->attempt(fn () => $this->staffId ? $svc->update(Staff::findOrFail($this->staffId), $data, auth()->user()) : $svc->create($data, auth()->user()));
        if ($done) {
            $this->redirect('/staff');
        }
    }

    public function delete(StaffService $svc): void
    {
        $this->authorize('salary.manage');
        if ($this->attempt(fn () => $svc->delete(Staff::findOrFail($this->staffId), auth()->user()))) {
            $this->redirect('/staff');
        }
    }

    public function render(StaffService $svc): View
    {
        $this->authorize('salary.manage');

        return view('livewire.salary.staff-form', [
            'users' => $svc->linkableUsers($this->staffId ?: null),
            'canDelete' => $this->staffId !== 0 && ! Staff::findOrFail($this->staffId)->payments()->exists(),
        ])->extends('layouts.app')->layoutData(['title' => __($this->staffId ? 'salary.title.edit' : 'salary.title.create')]);
    }
}
