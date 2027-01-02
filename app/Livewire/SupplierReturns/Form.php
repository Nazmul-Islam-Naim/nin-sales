<?php

namespace App\Livewire\SupplierReturns;

// spec: 018-supplier-return-debit-note

use App\Domain\SupplierReturns\SupplierReturnData;
use App\Domain\SupplierReturns\SupplierReturnRuleException;
use App\Domain\SupplierReturns\SupplierReturnService;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Form extends Component
{
    use UiHelpers;

    #[Locked]
    public int $purchaseId = 0;

    public string $purchaseNo = '';

    public string $supplierId = '';

    /** Purchase id chosen in the list of the supplier's purchases. */
    public string $choice = '';

    /** @var array<int|string,string> return quantity by purchase_item_id (purchased unit) */
    public array $qty = [];

    public string $reason = '';

    public string $date = '';

    /** Idempotency token: same value on every retry of this form, renewed by "new return". */
    public string $token = '';

    /** Debit note number after a successful save (shows the done panel). */
    public string $savedNo = '';

    public function mount(): void
    {
        $this->authorize('supplier_return.create');
        $this->resetForm();
        $pre = request()->query('purchase'); // "Return" button on the purchase page
        if (is_scalar($pre) && ctype_digit((string) $pre)) {
            $this->pickPurchase(Purchase::find((int) $pre));
        }
    }

    private function resetForm(): void
    {
        $this->date = now()->toDateString();
        $this->token = (string) Str::uuid();
        $this->qty = [];
        $this->reason = '';
        $this->savedNo = '';
    }

    public function newReturn(): void
    {
        $this->authorize('supplier_return.create');
        $this->resetForm();
        $this->purchaseId = 0;
        $this->choice = '';
        $this->purchaseNo = '';
        $this->resetErrorBag();
    }

    public function findPurchase(): void
    {
        $this->authorize('supplier_return.create');
        $this->resetErrorBag();
        $no = strtoupper(trim($this->purchaseNo));
        if ($no === '') {
            $this->addError('purchaseNo', __('supplier_returns.errors.purchase_missing'));

            return;
        }
        $this->pickPurchase(Purchase::where('purchase_no', $no)->first());
    }

    public function changePurchase(): void
    {
        $this->authorize('supplier_return.create');
        $this->purchaseId = 0;
        $this->choice = '';
        $this->qty = [];
        $this->resetErrorBag();
    }

    /** A corrected field drops its own old error (and the general one). */
    public function updated(string $name): void
    {
        if (str_starts_with($name, 'qty.') || in_array($name, ['date', 'reason'], true)) {
            $this->resetErrorBag([$name, 'form']);
        }
    }

    public function updatedSupplierId(): void
    {
        $this->choice = '';
    }

    public function updatedChoice(string $id): void
    {
        $this->authorize('supplier_return.create');
        $this->resetErrorBag();
        if (ctype_digit($id)) {
            $this->pickPurchase(Purchase::find((int) $id));
        }
    }

    private function pickPurchase(?Purchase $p): void
    {
        if (! $p || $p->status === 'void') {
            $this->addError('purchaseNo', __('supplier_returns.errors.'.($p ? 'purchase_void' : 'purchase_not_found')));

            return;
        }
        $this->purchaseId = (int) $p->id;
        $this->purchaseNo = $p->purchase_no;
        $this->qty = [];
    }

    /** Rows with a quantity typed, in the contract shape. */
    private function rows(): array
    {
        $rows = [];
        foreach ($this->qty as $id => $q) {
            $q = $this->num((string) $q);
            if ($q === '' || (is_numeric($q) && (float) $q == 0.0)) {
                continue;
            }
            $rows[] = ['purchase_item_id' => (int) $id, 'quantity' => $q];
        }

        return $rows;
    }

    public function save(SupplierReturnService $svc): mixed
    {
        $this->authorize('supplier_return.create');
        if ($this->savedNo !== '' || $this->purchaseId === 0) { // double click after success
            return null;
        }
        $this->resetErrorBag();
        $rows = $this->rows();
        foreach ($rows as $r) {
            if (! $this->isQty($r['quantity'])) {
                $this->addError('qty.'.$r['purchase_item_id'], __('supplier_returns.errors.quantity_invalid'));
            }
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return null;
        }
        if ($rows === []) {
            $this->addError('form', __('supplier_returns.errors.no_items'));

            return null;
        }
        try {
            $note = $svc->create(new SupplierReturnData(
                purchaseId: $this->purchaseId,
                items: $rows,
                reason: trim($this->reason) ?: null,
                date: $this->date ?: now()->toDateString(),
                idempotencyToken: $this->token,
            ), auth()->user());
        } catch (ValidationException $e) {
            $this->addServiceErrors($e, $rows);

            return null;
        } catch (AuthorizationException) {
            $this->addError('form', __('supplier_returns.errors.forbidden'));

            return null;
        } catch (SupplierReturnRuleException $e) {
            $this->addError('form', $this->ruleText($e));

            return null;
        }
        $this->savedNo = $note->return_no;

        return null;
    }

    public function render(SupplierReturnService $svc): View
    {
        $this->authorize('supplier_return.create');
        $u = auth()->user();
        $purchase = null;
        $returnable = [];
        $preview = null;
        if ($this->purchaseId && $this->savedNo === '') {
            $purchase = Purchase::with(['supplier', 'items.unit.product' => fn ($q) => $q->withTrashed()->select(Product::PUBLIC_COLUMNS)])->findOrFail($this->purchaseId);
            $returnable = $svc->returnable($purchase, $u);
            $preview = $svc->preview($this->purchaseId, $this->rows(), $u);
        }

        return view('livewire.supplier-returns.form', [
            'purchase' => $purchase,
            'returnable' => $returnable,
            'preview' => $preview && $preview['lines'] ? $preview : null,
            'showCost' => $u->can('purchase.create') || $u->can('product.view_cost'), // same rule as the purchase detail
            'suppliers' => $purchase || $this->savedNo !== '' ? collect() : Supplier::withTrashed()->whereIn('id', Purchase::where('status', 'active')->select('supplier_id'))->orderBy('name')->pluck('name', 'id'),
            'purchases' => $purchase || ! ctype_digit($this->supplierId) ? collect() : Purchase::where('supplier_id', (int) $this->supplierId)->where('status', 'active')->orderByDesc('purchase_date')->orderByDesc('id')->limit(100)->get(['id', 'purchase_no', 'purchase_date']),
        ])->extends('layouts.app')->layoutData(['title' => __('supplier_returns.title.create')]);
    }
}
