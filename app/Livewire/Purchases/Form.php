<?php

namespace App\Livewire\Purchases;

// contract: 010-purchase-and-supplier-payment v1

use App\Domain\Accounts\AccountService;
use App\Domain\Products\ProductLookup;
use App\Domain\Purchases\PurchaseData;
use App\Domain\Purchases\PurchaseRuleException;
use App\Domain\Purchases\PurchaseService;
use App\Domain\Suppliers\SupplierBalance;
use App\Domain\Vat\TaxSettings;
use App\Domain\Vat\VatService;
use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class Form extends Component
{
    use UiHelpers;

    public string $date = '';

    public string $invoiceNo = '';

    public string $note = '';

    public string $productSearch = '';

    /** @var list<array{unit_id:string,product_id:int,name:string,sku:string,track_expiry:bool,vat_category_id:?int,units:list<array{id:int,name:string,qty:string}>,quantity:string,unit_cost:string,expiry:string,vat:?string}> vat null = the suggested amount */
    public array $rows = [];

    public string $paidNow = '';

    public string $accountId = '';

    /** Idempotency token: same value on every retry of this form. */
    public string $token = '';

    public function mount(): void
    {
        $this->authorize('purchase.create');
        $this->date = now()->toDateString();
        $this->token = (string) Str::uuid();
        $this->accountId = (string) (app(AccountService::class)->picker()->first()->id ?? '');
    }

    public function addProduct(int $unitId): void
    {
        $this->authorize('purchase.create');
        $u = ProductUnit::with(['product' => fn ($q) => $q->select(Product::PUBLIC_COLUMNS)])->find($unitId);
        if (! $u || ! $u->product || ! $u->product->is_active) {
            return;
        }
        foreach ($this->rows as $i => $r) { // same product + unit again (e.g. a barcode scan): add one to the quantity
            if ((int) $r['unit_id'] === $u->id) {
                $this->rows[$i]['quantity'] = (string) ((float) $this->num($r['quantity']) + 1);
                $this->afterAdd($i);

                return;
            }
        }
        $p = $u->product;
        $this->rows[] = [
            'unit_id' => (string) $u->id, 'product_id' => $p->id, 'name' => app()->getLocale() === 'bn' ? ($p->name_bn ?: $p->name_en) : ($p->name_en ?: $p->name_bn),
            'sku' => (string) $p->sku, 'track_expiry' => (bool) $p->track_expiry, 'vat_category_id' => $p->vat_category_id,
            'units' => ProductUnit::where('product_id', $p->id)->orderByDesc('is_base')->orderBy('qty_in_base')->get()
                ->map(fn ($x) => ['id' => $x->id, 'name' => $x->unit_name, 'qty' => rtrim(rtrim((string) $x->qty_in_base, '0'), '.')])->all(),
            'quantity' => '1', 'unit_cost' => '', 'expiry' => '', 'vat' => null,
        ];
        $this->afterAdd(array_key_last($this->rows));
    }

    private function afterAdd(int $index): void
    {
        $this->productSearch = '';
        $this->dispatch('focus-field', selector: '[data-qty="'.$index.'"]');
    }

    public function addFirst(ProductLookup $lookup): void
    {
        $first = $lookup->search($this->productSearch, 1)->first();
        if ($first) {
            $this->addProduct($first->unit->id);
        }
    }

    /** What the supplier's invoice says. An empty field means no VAT. */
    public function setVat(int $i, string $amount): void
    {
        $this->authorize('purchase.create');
        if (isset($this->rows[$i])) {
            $this->rows[$i]['vat'] = $this->num($amount) === '' ? '0' : $this->num($amount);
            $this->resetErrorBag("rows.$i.vat_amount");
        }
    }

    public function removeRow(int $i): void
    {
        unset($this->rows[$i]);
        $this->rows = array_values($this->rows);
        $this->resetErrorBag();
    }

    /** @return array{lines:list<string>,subtotal:string,vats:list<string>,vat:string} preview only; the service is the authority */
    private function totals(): array
    {
        $lines = [];
        $sub = '0.00';
        foreach ($this->rows as $r) {
            $q = $this->num($r['quantity']);
            $c = $this->num($r['unit_cost']);
            $line = $this->isAmount($q, 3) && $this->isAmount($c, 4) ? bcadd(bcmul($q, $c, 6), '0.005', 2) : '0.00';
            $lines[] = $line;
            $sub = bcadd($sub, $line, 2);
        }

        $vats = app(VatService::class)->suggestPurchaseVat(
            array_map(fn ($l, $r) => ['net' => $l, 'category_id' => $r['vat_category_id']], $lines, $this->rows),
            Carbon::hasFormat($this->date, 'Y-m-d') ? Carbon::parse($this->date) : now(),
        );
        foreach ($this->rows as $i => $r) {
            $vats[$i] = $r['vat'] ?? $vats[$i];
        }

        return ['lines' => $lines, 'subtotal' => $sub, 'vats' => $vats, 'vat' => array_reduce($vats, fn ($c, $v) => bcadd($c, $this->isAmount($v) ? $v : '0', 2), '0.00')];
    }

    public function save(PurchaseService $svc): mixed
    {
        $this->authorize('purchase.create');
        $this->resetErrorBag();
        $bad = false;
        $items = [];
        foreach ($this->rows as $i => $r) {
            $q = $this->num($r['quantity']);
            $c = $this->num($r['unit_cost']);
            if (! $this->isAmount($q, 3)) {
                $this->addError("rows.$i.quantity", __('purchases.errors.quantity'));
                $bad = true;
            }
            if (! $this->isAmount($c, 4)) {
                $this->addError("rows.$i.unit_cost", __('purchases.errors.unit_cost'));
                $bad = true;
            }
            $items[] = ['product_unit_id' => (int) $r['unit_id'], 'quantity' => $q, 'unit_cost' => $c, 'expiry_date' => $r['track_expiry'] && $r['expiry'] !== '' ? $r['expiry'] : null] + ($r['vat'] === null ? [] : ['vat_amount' => $r['vat']]);
        }
        $paid = $this->num($this->paidNow) === '' ? '0' : $this->num($this->paidNow);
        if (! $this->isAmount($paid)) {
            $this->addError('paidNow', __('purchases.errors.paid_amount'));
            $bad = true;
        }
        if ($bad) {
            $this->addError('form', __('purchases.errors.save_failed'));

            return null;
        }

        try {
            $p = $svc->record(new PurchaseData(
                supplierId: (int) $this->supplierId,
                date: $this->date,
                supplierInvoiceNo: trim($this->invoiceNo) ?: null,
                note: trim($this->note) ?: null,
                items: $items,
                paidAmount: $paid,
                accountId: bccomp($paid, '0', 2) > 0 && ctype_digit($this->accountId) ? (int) $this->accountId : null,
                token: $this->token,
            ), auth()->user());
        } catch (ValidationException $e) {
            $this->addServiceErrors($e, ['supplier_id' => 'supplierId', 'paid_amount' => 'paidNow', 'account_id' => 'accountId', 'items' => 'items']);
            $this->addError('form', __('purchases.errors.save_failed'));

            return null;
        } catch (AuthorizationException) {
            $this->addError('form', __('purchases.errors.forbidden'));

            return null;
        } catch (PurchaseRuleException $e) {
            $this->addError('form', $this->ruleText($e));

            return null;
        }

        session()->flash('purchase_saved', true);

        return $this->redirect('/purchases/'.$p->purchase_no);
    }

    public function render(ProductLookup $lookup, AccountService $accounts, SupplierBalance $balance): View
    {
        $this->authorize('purchase.create');
        $t = $this->totals();
        $paid = $this->num($this->paidNow);
        $paid = $this->isAmount($paid) ? $paid : '0';
        $due = ctype_digit($this->supplierId) ? ($balance->for([(int) $this->supplierId])[(int) $this->supplierId]['due'] ?? null) : null;

        return view('livewire.purchases.form', [
            'suppliers' => $this->supplierResults(),
            'found' => trim($this->productSearch) === '' ? collect() : $lookup->search($this->productSearch, 8),
            'accountList' => $accounts->list(['active' => true]),
            'lines' => $t['lines'],
            'subtotal' => $t['subtotal'],
            'paidShown' => $paid,
            'taxOn' => app(TaxSettings::class)->isOn(),
            'vats' => $t['vats'],
            'vatTotal' => $t['vat'],
            'total' => bcadd($t['subtotal'], $t['vat'], 2),
            'dueAfter' => bcsub(bcadd($t['subtotal'], $t['vat'], 2), $paid, 2),
            'supplierDue' => $due,
        ])->extends('layouts.app')->layoutData(['title' => __('purchases.title.create')]);
    }
}
