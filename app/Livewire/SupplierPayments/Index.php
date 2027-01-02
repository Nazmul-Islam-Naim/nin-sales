<?php

namespace App\Livewire\SupplierPayments;

// contract: 010-purchase-and-supplier-payment v1

use App\Domain\Accounts\AccountService;
use App\Domain\Purchases\PurchaseRuleException;
use App\Domain\Purchases\SupplierPaymentService;
use App\Livewire\Purchases\UiHelpers;
use App\Models\Cheque;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use UiHelpers, WithPagination;

    #[Url(except: '')]
    public string $supplier = '';

    #[Url(except: '')]
    public string $accountFilter = '';

    #[Url(except: '')]
    public string $dateFrom = '';

    #[Url(except: '')]
    public string $dateTo = '';

    /** '' | active | reversed */
    #[Url(except: '')]
    public string $status = '';

    #[Locked]
    public int $reverseId = 0;

    public string $reason = '';

    public string $dialogError = '';

    public function mount(): void
    {
        $this->authorize('supplier_payment.view');
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['supplier', 'accountFilter', 'dateFrom', 'dateTo', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function openReverse(int $id): void
    {
        $this->authorize('supplier_payment.reverse');
        $this->reverseId = $id;
        $this->reason = '';
        $this->dialogError = '';
    }

    public function closeDialog(): void
    {
        $this->reverseId = 0;
        $this->reason = '';
        $this->dialogError = '';
    }

    public function confirmReverse(SupplierPaymentService $svc): void
    {
        $this->authorize('supplier_payment.reverse');
        $this->dialogError = '';
        if (trim($this->reason) === '') {
            $this->dialogError = __('purchases.errors.reason_required');

            return;
        }
        try {
            $svc->reverse(SupplierPayment::findOrFail($this->reverseId), trim($this->reason), auth()->user());
        } catch (PurchaseRuleException $e) {
            $this->dialogError = $this->ruleText($e);

            return;
        } catch (ValidationException $e) {
            $this->dialogError = (string) collect($e->errors())->flatten()->first();

            return;
        } catch (AuthorizationException) {
            $this->dialogError = __('purchases.errors.forbidden');

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __('purchases.toast.reversed'));
    }

    public function render(SupplierPaymentService $svc, AccountService $accounts): View
    {
        $this->authorize('supplier_payment.view');
        $page = $svc->search([
            'supplier_id' => ctype_digit($this->supplier) ? (int) $this->supplier : null,
            'account_id' => ctype_digit($this->accountFilter) ? (int) $this->accountFilter : null,
            'from' => $this->dateFrom ?: null,
            'to' => $this->dateTo ?: null,
            'status' => in_array($this->status, ['active', 'reversed'], true) ? $this->status : null,
        ], 25);
        $all = $accounts->list();
        $u = auth()->user();

        return view('livewire.supplier-payments.index', [
            'payments' => $page,
            'suppliers' => Supplier::query()->orderBy('name')->pluck('name', 'id'),
            'accountNames' => $all->pluck('name', 'id'),
            'reversing' => $this->reverseId ? SupplierPayment::find($this->reverseId) : null,
            'canCreate' => $u->can('supplier_payment.create'),
            'canReverse' => $u->can('supplier_payment.reverse'),
            'chequeNos' => Cheque::whereIn('supplier_payment_id', collect($page->items())->pluck('id'))->where('status', 'cleared')->pluck('cheque_no', 'supplier_payment_id'),
            'users' => User::whereIn('id', collect($page->items())->pluck('reversed_by')->filter()->unique())->pluck('name', 'id'),
            'filtered' => $this->supplier !== '' || $this->accountFilter !== '' || $this->dateFrom !== '' || $this->dateTo !== '' || $this->status !== '',
        ])->extends('layouts.app')->layoutData(['title' => __('purchases.title.payments')]);
    }
}
