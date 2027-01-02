<?php

namespace App\Livewire\CreditApprovals;

// spec: 031-credit-approval

use App\Domain\Credit\CreditApprovalService;
use App\Domain\Invoices\InvoiceRuleException;
use App\Models\CreditApproval;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(except: 'pending')]
    public string $state = 'pending';

    #[Locked]
    public ?int $rejecting = null;

    public string $reason = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function show(string $state): void
    {
        $this->state = $state;
        $this->resetPage();
    }

    public function approve(int $id, CreditApprovalService $svc): void
    {
        $this->run(fn () => $svc->approve($id, auth()->user()), 'credit.approved_toast');
    }

    public function openReject(int $id): void
    {
        $this->authorize('credit.approve');
        $this->resetErrorBag();
        $this->reason = '';
        $this->rejecting = $id;
    }

    public function closeDialog(): void
    {
        $this->rejecting = null;
    }

    public function reject(CreditApprovalService $svc): void
    {
        if ($this->rejecting === null) {
            return;
        }
        $this->run(fn () => $svc->reject($this->rejecting, $this->reason, auth()->user()), 'credit.rejected_toast');
        $this->rejecting = null;
    }

    private function run(callable $work, string $toast): void
    {
        $this->resetErrorBag();
        try {
            $work();
        } catch (InvoiceRuleException $e) {
            $this->addError('form', __($e->getMessage()));

            return;
        }
        $this->dispatch('toast', type: 'ok', message: __($toast));
    }

    public function render(CreditApprovalService $svc): View
    {
        $state = in_array($this->state, CreditApproval::STATES, true) ? $this->state : '';

        return view('livewire.credit-approvals.index', [
            'rows' => $svc->search($state, auth()->user()),
            'canApprove' => auth()->user()->can('credit.approve'),
            'canInvoice' => auth()->user()->can('invoice.view'),
        ])->extends('layouts.app')->layoutData(['title' => __('credit.title')]);
    }
}
