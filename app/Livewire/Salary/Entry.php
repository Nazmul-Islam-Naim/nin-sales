<?php

namespace App\Livewire\Salary;

// spec: 022-staff-and-salary (I3)

use App\Domain\Accounts\AccountService;
use App\Domain\Salary\SalaryData;
use App\Domain\Salary\SalaryQuery;
use App\Domain\Salary\SalaryService;
use App\Domain\Salary\StaffService;
use App\Models\Staff;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class Entry extends Component
{
    use UiHelpers;

    #[Url(as: 'staff', except: '')]
    public string $staffId = '';

    public string $type = 'salary';

    public string $month = '';

    public string $amount = '';

    public string $accountId = '';

    public string $date = '';

    public string $note = '';

    public string $token = '';

    /** Entry number after a successful save. */
    #[Locked]
    public string $savedNo = '';

    public function mount(AccountService $accounts): void
    {
        $this->authorize('salary.pay');
        $this->month = today()->format('Y-m');
        $this->date = today()->toDateString();
        $this->accountId = (string) $accounts->picker()->first()?->id;
        $this->token = (string) Str::uuid();
    }

    public function updated(string $name): void
    {
        $this->resetErrorBag($name);
    }

    public function save(SalaryService $svc): void
    {
        $this->authorize('salary.pay');
        $data = new SalaryData(
            (int) $this->staffId, $this->type, $this->month, $this->num($this->amount),
            $this->type !== 'deduction' && ctype_digit($this->accountId) ? (int) $this->accountId : null,
            $this->date, $this->note, $this->token,
        );
        $no = '';
        $done = $this->attempt(function () use ($svc, $data, &$no) {
            $no = $svc->pay($data, auth()->user())->payment->entry_no;
        });
        if ($done) {
            $this->savedNo = $no;
            $this->reset('amount', 'note');
            $this->token = (string) Str::uuid();
            $this->dispatch('toast', type: 'ok', message: __('salary.toast.paid', ['no' => $no]));
        }
    }

    public function render(SalaryService $svc, SalaryQuery $query, StaffService $staffService, AccountService $accounts): View
    {
        $this->authorize('salary.pay');
        $u = auth()->user();
        $staff = ctype_digit($this->staffId) ? Staff::where('is_active', true)->find($this->staffId) : null;

        return view('livewire.salary.entry', [
            'staffNames' => $staffService->picker(),
            'accounts' => $accounts->picker()->pluck('name', 'id'),
            'summary' => $staff && $u->can('salary.view') ? $query->monthSummary($staff, $this->month, $u) : null,
            'warnings' => $svc->warnings($staff?->id, $this->type, $this->month, $this->num($this->amount), ctype_digit($this->accountId) ? (int) $this->accountId : null),
            'canView' => $u->can('salary.view'),
        ])->extends('layouts.app')->layoutData(['title' => __('salary.title.entry')]);
    }
}
