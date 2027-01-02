<?php

namespace App\Livewire\SupplierReturns;

// spec: 018-supplier-return-debit-note

use App\Domain\SupplierReturns\SupplierReturnRuleException;
use App\Domain\SupplierReturns\SupplierReturnService;
use App\Domain\Suppliers\SupplierBalance;
use App\Models\SupplierReturn;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    use UiHelpers;

    /** Resolved once from the route value (DN number or id); the number is what the service finds by. */
    #[Locked]
    public string $ref = '';

    public bool $voidOpen = false;

    public string $voidReason = '';

    public string $dialogError = '';

    /** Route value: model, debit note number (DN-000001) or id. */
    public function mount(mixed $supplier_return = null): void
    {
        $this->authorize('purchase.view');
        $this->ref = is_object($supplier_return) ? (string) $supplier_return->getKey() : (string) $supplier_return;
        app(SupplierReturnService::class)->find(ctype_digit($this->ref) ? (int) $this->ref : $this->ref, auth()->user()); // 404 when unknown
    }

    public function openVoid(): void
    {
        $this->authorize('supplier_return.void');
        $this->voidOpen = true;
        $this->voidReason = '';
        $this->dialogError = '';
    }

    public function closeDialog(): void
    {
        $this->voidOpen = false;
        $this->voidReason = '';
        $this->dialogError = '';
    }

    private function load(SupplierReturnService $svc): SupplierReturn
    {
        return $svc->find(ctype_digit($this->ref) ? (int) $this->ref : $this->ref, auth()->user());
    }

    public function confirmVoid(SupplierReturnService $svc): void
    {
        $this->authorize('supplier_return.void');
        $this->dialogError = '';
        $reason = trim($this->voidReason);
        if ($reason === '') {
            $this->dialogError = __('supplier_returns.errors.reason_required');

            return;
        }
        if (mb_strlen($reason) > 255) {
            $this->dialogError = __('supplier_returns.errors.reason_too_long');

            return;
        }
        try {
            $svc->void($this->load($svc), $reason, auth()->user());
        } catch (SupplierReturnRuleException $e) {
            $this->dialogError = $this->ruleText($e);

            return;
        } catch (ValidationException $e) {
            $this->dialogError = __((string) collect($e->errors())->flatten()->first());

            return;
        } catch (AuthorizationException) {
            $this->dialogError = __('supplier_returns.errors.forbidden');

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __('supplier_returns.toast.voided'));
    }

    public function render(SupplierReturnService $svc, SupplierBalance $balance): View
    {
        $this->authorize('purchase.view');
        $u = auth()->user();
        $note = $this->load($svc);
        $due = $balance->for([(int) $note->supplier_id])[(int) $note->supplier_id]['due'];

        return view('livewire.supplier-returns.show', [
            'note' => $note,
            'dueNow' => $due,
            'dueWithout' => $note->status === 'active' ? bcadd($due, (string) $note->total, 2) : null,
            'showCost' => $u->can('purchase.create') || $u->can('product.view_cost'), // same rule as the purchase detail
            'canVoid' => $u->can('supplier_return.void') && $note->status !== 'void',
        ])->extends('layouts.app')->layoutData(['title' => __('supplier_returns.title.show')]);
    }
}
