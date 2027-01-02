<?php

namespace App\Livewire\Payments;

// contract: 013-payment-collection v1

use App\Domain\Accounts\AccountService;
use App\Domain\Payments\AdvanceNeedsConfirmation;
use App\Domain\Payments\PaymentData;
use App\Domain\Payments\PaymentRuleException;
use App\Domain\Payments\PaymentService;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Retailers\RetailerService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class Form extends Component
{
    use UiHelpers;

    public string $retailerId = '';

    public string $retailerName = '';

    public string $retailerSearch = '';

    public string $amount = '';

    public string $accountId = '';

    public string $date = '';

    public string $note = '';

    public string $reference = '';

    /** Idempotency token: same value on every retry of this form, renewed by "new collection". */
    public string $token = '';

    public bool $confirmOpen = false;

    /** Payment number after a successful save (shows the done panel). */
    public string $savedNo = '';

    public function mount(): void
    {
        $this->authorize('payment.create');
        $this->resetForm();
        $pre = request()->query('retailer'); // "Collect payment" button on the retailer page
        if (is_scalar($pre) && ctype_digit((string) $pre)) {
            $this->pickRetailer((int) $pre);
        }
    }

    private function resetForm(): void
    {
        $this->date = now()->toDateString();
        $this->token = (string) Str::uuid();
        $this->accountId = (string) (app(AccountService::class)->picker()->first()->id ?? '');
        $this->amount = '';
        $this->note = '';
        $this->reference = '';
        $this->confirmOpen = false;
        $this->savedNo = '';
    }

    public function newCollection(): void
    {
        $this->authorize('payment.create');
        $this->resetForm();
        $this->retailerId = '';
        $this->retailerName = '';
        $this->resetErrorBag();
    }

    public function pickRetailer(int $id): void
    {
        $this->authorize('payment.create');
        $r = app(RetailerService::class)->find($id);
        $this->retailerId = (string) $r->id; // an inactive retailer may still pay
        $this->retailerName = $r->shop_name.' ('.$r->code.')';
        $this->retailerSearch = '';
        $this->resetErrorBag('retailerId');
    }

    public function clearRetailer(): void
    {
        $this->retailerId = '';
        $this->retailerName = '';
    }

    /** "সব বাকি": fill the current due when it is positive. */
    public function fillDue(RetailerBalance $balance): void
    {
        if (! ctype_digit($this->retailerId)) {
            return;
        }
        $due = $balance->for([(int) $this->retailerId])[(int) $this->retailerId]['due'] ?? '0';
        if (bccomp($due, '0', 2) > 0) {
            $this->amount = $due;
        }
    }

    public function updated(string $name): void
    {
        if ($name !== 'retailerSearch') {
            $this->confirmOpen = false;
        }
    }

    public function save(PaymentService $svc, bool $confirm = false): mixed
    {
        $this->authorize('payment.create');
        if ($this->savedNo !== '') { // double click after success
            return null;
        }
        $this->resetErrorBag();
        $this->confirmOpen = false;
        if (! ctype_digit($this->retailerId)) {
            $this->addError('retailerId', __('payments.errors.retailer_missing'));

            return null;
        }
        $amount = $this->num($this->amount);
        if (! $this->isAmount($amount)) {
            $this->addError('amount', __('payments.errors.amount_invalid'));

            return null;
        }
        try {
            $p = $svc->collect(new PaymentData(
                retailerId: (int) $this->retailerId,
                amount: $amount,
                accountId: ctype_digit($this->accountId) ? (int) $this->accountId : null,
                paidOn: $this->date ?: now()->toDateString(),
                note: trim($this->note) ?: null,
                idempotencyToken: $this->token,
                confirmAdvance: $confirm,
                reference: $this->reference,
            ), auth()->user());
        } catch (AdvanceNeedsConfirmation) {
            $this->confirmOpen = true;

            return null;
        } catch (ValidationException $e) {
            $this->addServiceErrors($e);

            return null;
        } catch (AuthorizationException) {
            $this->addError('form', __('payments.errors.forbidden'));

            return null;
        } catch (PaymentRuleException $e) {
            $this->addError('form', $this->ruleText($e));

            return null;
        }
        $this->savedNo = $p->payment_no;

        return null;
    }

    public function confirmAndSave(PaymentService $svc): mixed
    {
        return $this->save($svc, true);
    }

    public function closeConfirm(): void
    {
        $this->confirmOpen = false;
    }

    public function render(PaymentService $svc, AccountService $accounts, RetailerService $retailers, RetailerBalance $balance): View
    {
        $this->authorize('payment.create');
        $rid = ctype_digit($this->retailerId) ? (int) $this->retailerId : 0;
        $bal = $rid ? ($balance->for([$rid])[$rid] ?? null) : null;
        $amount = $this->num($this->amount);
        $valid = $this->isAmount($amount) && bccomp($amount, '0', 2) > 0;
        $preview = $rid && $valid
            ? $svc->preview($rid, $amount, ctype_digit($this->accountId) ? (int) $this->accountId : null, $this->date ?: null)
            : null;

        return view('livewire.payments.form', [
            'retailers' => trim($this->retailerSearch) === '' ? collect() : $retailers->picker(trim($this->retailerSearch), 8),
            'accountList' => $accounts->list(['active' => true]),
            'bal' => $bal,
            'preview' => $preview,
            'canPrint' => Route::has('payments.receipt'), // no receipt route yet: hidden
        ])->extends('layouts.app')->layoutData(['title' => __('payments.title.create')]);
    }
}
