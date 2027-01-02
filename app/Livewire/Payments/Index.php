<?php

namespace App\Livewire\Payments;

// contract: 013-payment-collection v1

use App\Domain\Accounts\AccountService;
use App\Domain\Payments\PaymentRuleException;
use App\Domain\Payments\PaymentService;
use App\Models\Cheque;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Retailer;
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
    public string $q = '';

    #[Url(except: '')]
    public string $retailer = '';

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
        $this->authorize('payment.view');
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['q', 'retailer', 'accountFilter', 'dateFrom', 'dateTo', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function openReverse(int $id): void
    {
        $this->authorize('payment.reverse');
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

    public function confirmReverse(PaymentService $svc): void
    {
        $this->authorize('payment.reverse');
        $this->dialogError = '';
        $reason = trim($this->reason);
        if ($reason === '') {
            $this->dialogError = __('payments.errors.reason_required');

            return;
        }
        if (mb_strlen($reason) > 255) {
            $this->dialogError = __('payments.errors.reason_too_long');

            return;
        }
        try {
            $svc->reverse(Payment::findOrFail($this->reverseId), $reason, auth()->user());
        } catch (PaymentRuleException $e) {
            $this->dialogError = $this->ruleText($e);

            return;
        } catch (ValidationException $e) {
            $this->dialogError = (string) collect($e->errors())->flatten()->first();

            return;
        } catch (AuthorizationException) {
            $this->dialogError = __('payments.errors.forbidden');

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __('payments.toast.reversed'));
    }

    public function render(PaymentService $svc, AccountService $accounts): View
    {
        $this->authorize('payment.view');
        $u = auth()->user();
        $page = $svc->search([
            'q' => trim($this->q) ?: null,
            'retailer_id' => ctype_digit($this->retailer) ? (int) $this->retailer : null,
            'account_id' => ctype_digit($this->accountFilter) ? (int) $this->accountFilter : null,
            'from' => $this->dateFrom ?: null,
            'to' => $this->dateTo ?: null,
            'status' => in_array($this->status, ['active', 'reversed'], true) ? $this->status : null,
        ], $u, 25);
        $items = collect($page->items());

        return view('livewire.payments.index', [
            'payments' => $page,
            'retailers' => Retailer::withTrashed()->orderBy('shop_name')->pluck('shop_name', 'id'),
            'accountNames' => $accounts->list()->pluck('name', 'id'),
            'invoiceNos' => Invoice::whereIn('id', $items->pluck('invoice_id')->filter()->unique())->pluck('invoice_no', 'id'),
            'chequeNos' => Cheque::whereIn('payment_id', $items->pluck('id'))->where('status', 'cleared')->pluck('cheque_no', 'payment_id'),
            'users' => User::whereIn('id', $items->pluck('created_by')->merge($items->pluck('reversed_by'))->filter()->unique())->pluck('name', 'id'),
            'reversing' => $this->reverseId ? Payment::find($this->reverseId) : null,
            'canCreate' => $u->can('payment.create'),
            'canReverse' => $u->can('payment.reverse'),
            'filtered' => $this->q !== '' || $this->retailer !== '' || $this->accountFilter !== '' || $this->dateFrom !== '' || $this->dateTo !== '' || $this->status !== '',
        ])->extends('layouts.app')->layoutData(['title' => __('payments.title.index')]);
    }
}
