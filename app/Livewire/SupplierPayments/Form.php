<?php

namespace App\Livewire\SupplierPayments;

// contract: 010-purchase-and-supplier-payment v1

use App\Domain\Accounts\AccountService;
use App\Domain\Purchases\PurchaseRuleException;
use App\Domain\Purchases\PurchaseService;
use App\Domain\Purchases\SupplierPaymentService;
use App\Domain\Suppliers\SupplierBalance;
use App\Livewire\Purchases\UiHelpers;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class Form extends Component
{
    use UiHelpers;

    public string $amount = '';

    public string $accountId = '';

    public string $date = '';

    public string $purchaseId = '';

    public string $note = '';

    public string $reference = '';

    public function mount(): void
    {
        $this->authorize('supplier_payment.create');
        $this->date = now()->toDateString();
        $this->accountId = (string) (app(AccountService::class)->picker()->first()->id ?? '');
        $sid = request()->query('supplier'); // "Pay supplier" button on the supplier page
        if (is_scalar($sid) && ctype_digit((string) $sid)) {
            $this->pickSupplier((int) $sid);
        }
    }

    public function updatedSupplierId(): void
    {
        $this->purchaseId = '';
    }

    public function save(SupplierPaymentService $svc): mixed
    {
        $this->authorize('supplier_payment.create');
        $this->resetErrorBag();
        $amount = $this->num($this->amount);
        if (! $this->isAmount($amount)) {
            $this->addError('amount', __('purchases.errors.amount_format'));

            return null;
        }
        try {
            $svc->create(
                (int) $this->supplierId, $amount, (int) $this->accountId, $this->date,
                ctype_digit($this->purchaseId) ? (int) $this->purchaseId : null, trim($this->note) ?: null, auth()->user(), $this->reference,
            );
        } catch (ValidationException $e) {
            $this->addServiceErrors($e, ['supplier_id' => 'supplierId', 'account_id' => 'accountId', 'purchase_id' => 'purchaseId', 'paid_on' => 'date', 'reference' => 'reference']);

            return null;
        } catch (AuthorizationException) {
            $this->addError('form', __('purchases.errors.forbidden'));

            return null;
        } catch (PurchaseRuleException $e) {
            $this->addError('form', $this->ruleText($e));

            return null;
        }

        return $this->redirect('/supplier-payments');
    }

    public function render(SupplierPaymentService $svc, PurchaseService $purchases, AccountService $accounts, SupplierBalance $balance): View
    {
        $this->authorize('supplier_payment.create');
        $sid = ctype_digit($this->supplierId) ? (int) $this->supplierId : 0;
        $amount = $this->num($this->amount);
        $warning = $sid && $this->isAmount($amount) && bccomp($amount, '0', 2) > 0 ? $svc->overpaymentWarning($sid, $amount) : null;

        return view('livewire.supplier-payments.form', [
            'suppliers' => $this->supplierResults(),
            'due' => $sid ? ($balance->for([$sid])[$sid]['due'] ?? null) : null,
            'accountList' => $accounts->list(['active' => true]),
            'purchaseList' => $sid ? $purchases->search(['supplier_id' => $sid, 'status' => 'active'], 100)->items() : [],
            'warning' => $warning,
        ])->extends('layouts.app')->layoutData(['title' => __('purchases.title.payment_create')]);
    }
}
