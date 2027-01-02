<?php

namespace App\Livewire\Invoices;

// contract: 012-order-and-invoice v1

use App\Domain\Accounts\AccountService;
use App\Domain\Credit\CreditApprovalNeeded;
use App\Domain\Credit\CreditApprovalService;
use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoicePreview;
use App\Domain\Invoices\InvoiceRuleException;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Invoices\NeedsConfirmation;
use App\Domain\Invoices\PaymentRecorder;
use App\Domain\Products\ProductLookup;
use App\Domain\Quotations\QuotationService;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Retailers\RetailerService;
use App\Domain\Shop\RequestInbox;
use App\Livewire\Products\Names;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Quotation;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Form extends Component
{
    use UiHelpers;

    public string $retailerId = '';

    public string $retailerName = '';

    public string $retailerSearch = '';

    public string $date = '';

    public string $note = '';

    public string $productSearch = '';

    /** @var list<array{unit_id:string,product_id:int,name:string,sku:string,units:list<array{id:int,name:string,qty:string,price:string}>,quantity:string,unit_price:string,discount:string}> */
    public array $rows = [];

    /** '' | amount | percent */
    public string $discountType = 'amount';

    public string $discountValue = '';

    public string $paidNow = '';

    public string $accountId = '';

    /** Idempotency token: same value on every retry of this form. */
    public string $token = '';

    public bool $confirmedOverLimit = false;

    public bool $confirmOpen = false;

    public bool $leaveOpen = false;

    /** Asking a manager to pass the credit limit (spec 031). */
    public bool $approvalOpen = false;

    public string $approvalNote = '';

    #[Locked]
    public ?int $approvalId = null;

    /** Website request or quotation this document is made from (spec 030). */
    #[Locked]
    public ?int $requestId = null;

    #[Locked]
    public ?int $quotationId = null;

    /** What the source is called, and what changed since it was written. */
    #[Locked]
    public string $sourceLabel = '';

    /** @var list<string> */
    #[Locked]
    public array $sourceNotes = [];

    /** Shared with the quotation form (spec 030), which overrides these four. */
    protected function ability(): string
    {
        return 'invoice.create';
    }

    protected function home(): string
    {
        return '/invoices';
    }

    protected function viewName(): string
    {
        return 'livewire.invoices.form';
    }

    protected function pageTitle(): string
    {
        return __('invoices.title.create');
    }

    public function mount(): void
    {
        $this->authorize($this->ability());
        $this->date = now()->toDateString();
        $this->token = (string) Str::uuid();
        $this->accountId = (string) (app(AccountService::class)->picker()->first()->id ?? '');
        $pre = request()->query('retailer');
        if (is_scalar($pre) && ctype_digit((string) $pre)) {
            $this->pickRetailer((int) $pre);
        }
        $this->fillFromSource();
    }

    /** ?request=ID or ?quotation=ID fills the form; the source is checked again when the document is saved. */
    protected function fillFromSource(): void
    {
        if ($id = $this->queryId('quotation')) {
            $q = app(QuotationService::class)->find($id, auth()->user());
            abort_unless($q->canBeOrdered(), 404);
            $this->quotationId = $q->id;
            $this->sourceLabel = __('quotations.from', ['no' => $q->quotation_no]);
            $this->fillFromQuotation($q);
        } elseif ($id = $this->queryId('request')) {
            $inbox = app(RequestInbox::class);
            $r = $inbox->find($id, auth()->user());
            abort_unless($r->canBeUsed(), 404);
            $this->requestId = $r->id;
            $this->sourceLabel = __('inbox.from', ['ref' => $r->reference, 'name' => $r->name]);
            if ($retailer = $inbox->retailerFor($r)) {
                $this->pickRetailer($retailer->id);
            }
            foreach ($r->items as $it) {
                $this->addLine((int) $it->product_unit_id, $it->product_name.' ('.$it->unit_name.')', (string) $it->qty);
            }
        }
    }

    protected function fillFromQuotation(Quotation $q): void
    {
        $this->pickRetailer($q->retailer_id);
        $keep = $q->state() !== 'expired' && $this->canChangePrice();
        if ($q->state() === 'expired') {
            $this->sourceNotes[] = __('quotations.notes.expired');
        }
        foreach ($q->items as $it) {
            $product = $it->unit?->product;
            $name = Names::pick($product?->name_bn, $product?->name_en).' ('.$it->unit?->unit_name.')';
            $i = $this->addLine($it->product_unit_id, $name, (string) $it->quantity, (string) $it->discount_amount);
            if ($i === null) {
                continue;
            }
            $now = (string) $this->rows[$i]['unit_price'];
            if ($keep) {
                $this->rows[$i]['unit_price'] = (string) $it->unit_price;
            }
            // Said when today's list price is not the one the offer was based on, or when the offered price cannot be kept.
            if (bccomp($now, (string) $it->list_price, 2) !== 0 || (! $keep && bccomp($now, (string) $it->unit_price, 2) !== 0)) {
                $this->sourceNotes[] = __('quotations.notes.price_moved', ['name' => $name, 'quoted' => Money::format($it->unit_price), 'now' => Money::format($now)]);
            }
        }
        $this->discountType = $q->discount_type ?? 'amount';
        $this->discountValue = bccomp((string) $q->discount_value, '0', 2) > 0 ? (string) $q->discount_value : '';
        $this->note = (string) $q->note;
    }

    /** Row index, or null when the product can no longer be sold (then it is named in a notice). */
    protected function addLine(int $unitId, string $name, string $quantity, string $discount = '0'): ?int
    {
        $others = $this->rows; // set aside, so two source lines of one unit stay two lines with their own prices
        $this->rows = [];
        $this->addProduct($unitId);
        $added = $this->rows[0] ?? null;
        $this->rows = $added ? [...$others, $added] : $others;
        if (! $added) {
            $this->sourceNotes[] = __('quotations.notes.unavailable', ['name' => $name]);

            return null;
        }
        $i = array_key_last($this->rows);
        $this->rows[$i]['quantity'] = rtrim(rtrim($quantity, '0'), '.');
        $this->rows[$i]['discount'] = bccomp($discount, '0', 2) > 0 ? $discount : '';

        return $i;
    }

    protected function queryId(string $key): ?int
    {
        $v = request()->query($key);

        return is_string($v) && ctype_digit($v) ? (int) $v : null;
    }

    /** Any change after a confirmation needs a fresh confirmation. */
    public function updated(string $name, mixed $value = null): void
    {
        if ($name !== 'confirmedOverLimit' && $name !== 'confirmOpen' && $name !== 'leaveOpen' && $name !== 'retailerSearch' && $name !== 'productSearch') {
            $this->confirmedOverLimit = false;
        }
        // A different unit means a different list price.
        if (preg_match('/^rows\.(\d+)\.unit_id$/', $name, $m) && isset($this->rows[(int) $m[1]])) {
            $i = (int) $m[1];
            foreach ($this->rows[$i]['units'] as $u) {
                if ((string) $u['id'] === (string) $value) {
                    $this->rows[$i]['unit_price'] = $u['price'];
                }
            }
        }
    }

    public function pickRetailer(int $id): void
    {
        $this->authorize($this->ability());
        $r = app(RetailerService::class)->find($id);
        if (! $r->is_active) {
            return;
        }
        $this->retailerId = (string) $r->id;
        $this->retailerName = $r->shop_name.' ('.$r->code.')';
        $this->retailerSearch = '';
        $this->confirmedOverLimit = false;
        $this->resetErrorBag('retailerId');
    }

    public function clearRetailer(): void
    {
        $this->retailerId = '';
        $this->retailerName = '';
        $this->confirmedOverLimit = false;
    }

    public function addProduct(int $unitId): void
    {
        $this->authorize($this->ability());
        $u = ProductUnit::with(['product' => fn ($q) => $q->select(Product::PUBLIC_COLUMNS)])->find($unitId);
        if (! $u || ! $u->product || ! $u->product->is_active) {
            return;
        }
        $this->confirmedOverLimit = false;
        foreach ($this->rows as $i => $r) { // same unit again (e.g. a barcode scan): add one to the quantity
            if ((int) $r['unit_id'] === $u->id) {
                $this->rows[$i]['quantity'] = (string) ((float) $this->num($r['quantity']) + 1);
                $this->afterAdd($i);

                return;
            }
        }
        $p = $u->product;
        $this->rows[] = [
            'unit_id' => (string) $u->id, 'product_id' => $p->id, 'name' => app()->getLocale() === 'bn' ? ($p->name_bn ?: $p->name_en) : ($p->name_en ?: $p->name_bn),
            'sku' => (string) $p->sku,
            'units' => ProductUnit::where('product_id', $p->id)->orderByDesc('is_base')->orderBy('qty_in_base')->get()
                ->map(fn ($x) => ['id' => $x->id, 'name' => $x->unit_name, 'qty' => rtrim(rtrim((string) $x->qty_in_base, '0'), '.'), 'price' => (string) $x->wholesale_price])->all(),
            'quantity' => '1', 'unit_price' => (string) $u->wholesale_price, 'discount' => '',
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

    public function removeRow(int $i): void
    {
        unset($this->rows[$i]);
        $this->rows = array_values($this->rows);
        $this->confirmedOverLimit = false;
        $this->resetErrorBag();
    }

    protected function canChangePrice(): bool
    {
        return (bool) auth()->user()?->can('invoice.change_price');
    }

    /** Price sent to the service: without invoice.change_price always the list price of the chosen unit. */
    private function priceFor(array $r): string
    {
        if (! $this->canChangePrice()) {
            return (string) (ProductUnit::whereKey((int) $r['unit_id'])->value('wholesale_price') ?? '0');
        }

        return $this->num($r['unit_price']);
    }

    /** @return array{0:?InvoiceData,1:bool} data and whether every field parsed (errors are added only when $report) */
    private function build(bool $report): array
    {
        $ok = true;
        $items = [];
        foreach ($this->rows as $i => $r) {
            $q = $this->num($r['quantity']);
            $p = $this->priceFor($r);
            $d = $this->num($r['discount']) === '' ? '0' : $this->num($r['discount']);
            foreach ([['quantity', $q, 3, 'quantity'], ['unit_price', $p, 2, 'price'], ['discount', $d, 2, 'discount']] as [$f, $v, $scale, $key]) {
                if (! $this->isAmount($v, $scale) || ($f === 'quantity' && bccomp($v, '0', 3) <= 0)) {
                    $ok = false;
                    if ($report) {
                        $this->addError("rows.$i.$f", __('invoices.errors.'.$key));
                    }
                }
            }
            $items[] = ['product_unit_id' => (int) $r['unit_id'], 'quantity' => $q, 'unit_price' => $p, 'discount_amount' => $d];
        }
        $dv = $this->num($this->discountValue) === '' ? '0' : $this->num($this->discountValue);
        if (! $this->isAmount($dv)) {
            $ok = false;
            $report && $this->addError('discountValue', __('invoices.errors.discount_invalid'));
        }
        $paid = $this->num($this->paidNow) === '' ? '0' : $this->num($this->paidNow);
        if (! $this->isAmount($paid)) {
            $ok = false;
            $report && $this->addError('paidNow', __('invoices.errors.paid_invalid'));
        }
        if (! $ok) {
            return [null, false];
        }

        $canPay = app(PaymentRecorder::class)->isAvailable();
        if (! $canPay) {
            $paid = '0';
        }

        return [new InvoiceData(
            retailerId: (int) $this->retailerId,
            date: $this->date,
            items: $items,
            discountType: bccomp($dv, '0', 2) > 0 && in_array($this->discountType, ['amount', 'percent'], true) ? $this->discountType : null,
            discountValue: $dv,
            paidAmount: $paid,
            accountId: bccomp($paid, '0', 2) > 0 && ctype_digit($this->accountId) ? (int) $this->accountId : null,
            note: trim($this->note) ?: null,
            token: $this->token,
            confirmedOverLimit: $this->confirmedOverLimit,
        ), true];
    }

    public function save(InvoiceService $svc): mixed
    {
        $this->authorize($this->ability());
        $this->resetErrorBag();
        $this->confirmOpen = false;
        if (! ctype_digit($this->retailerId)) {
            $this->addError('retailerId', __('invoices.errors.retailer_inactive'));
        }
        if (count($this->rows) === 0) {
            $this->addError('items', __('invoices.errors.no_items'));
        }
        [$data, $ok] = $this->build(true);
        if (! $ok || $this->getErrorBag()->isNotEmpty()) {
            $this->addError('form', __('invoices.errors.save_failed'));

            return null;
        }

        try {
            $url = $this->store($data, $svc);
        } catch (NeedsConfirmation) {
            $this->confirmOpen = true;

            return null;
        } catch (CreditApprovalNeeded) {
            $this->approvalOpen = true;

            return null;
        } catch (ValidationException $e) {
            $this->addServiceErrors($e);
            $this->addError('form', __('invoices.errors.save_failed'));

            return null;
        } catch (AuthorizationException) {
            $this->addError('form', __('invoices.errors.forbidden'));

            return null;
        } catch (InvoiceRuleException $e) {
            $this->addError('form', $this->ruleText($e));

            return null;
        }

        return $this->redirect($url);
    }

    /** Saves the document and returns where to go next. */
    protected function store(InvoiceData $data, InvoiceService $svc): string
    {
        $by = auth()->user();
        $inv = match (true) {
            $this->quotationId !== null => app(QuotationService::class)->toOrder($this->quotationId, $data, $by),
            $this->requestId !== null => app(RequestInbox::class)->toOrder($this->requestId, $data, $by),
            default => $svc->create($data, $by),
        };
        session()->flash('invoice_saved', true);

        return '/invoices/'.$inv->invoice_no;
    }

    /** The user accepted the over-limit warning: save again with the confirmation flag. */
    public function confirmAndSave(InvoiceService $svc): mixed
    {
        $this->authorize($this->ability());
        $this->confirmedOverLimit = true;

        return $this->save($svc);
    }

    /** The figures are worked out again here; the browser only sends the note. */
    public function askApproval(InvoiceService $svc, CreditApprovalService $approvals): void
    {
        $this->authorize('invoice.create');
        $preview = $this->previewOrNull($svc);
        if (! $preview) {
            $this->approvalOpen = false;

            return;
        }
        try {
            $this->approvalId = $approvals->request((int) $this->retailerId, $preview, $this->approvalNote, auth()->user())->id;
        } catch (ValidationException $e) {
            $this->addError('approvalNote', $e->validator->errors()->first());

            return;
        } catch (InvoiceRuleException $e) { // approved, paid or changed meanwhile: saving works or says why not
            $this->addError('form', $this->ruleText($e));
        }
        $this->approvalOpen = false;
    }

    public function closeApproval(): void
    {
        $this->approvalOpen = false;
    }

    public function closeConfirm(): void
    {
        $this->confirmOpen = false;
    }

    public function askLeave(): mixed
    {
        if ($this->confirmOpen || $this->leaveOpen || $this->approvalOpen) {
            return null;
        }
        if ($this->retailerId === '' && count($this->rows) === 0) {
            return $this->redirect($this->home());
        }
        $this->leaveOpen = true;

        return null;
    }

    public function closeLeave(): void
    {
        $this->leaveOpen = false;
    }

    public function leave(): mixed
    {
        return $this->redirect($this->home());
    }

    private function previewOrNull(InvoiceService $svc): ?InvoicePreview
    {
        if (! ctype_digit($this->retailerId) || count($this->rows) === 0) {
            return null;
        }
        [$data, $ok] = $this->build(false);
        if (! $ok) {
            return null;
        }
        try {
            return $svc->preview($data, auth()->user(), $this->ability());
        } catch (ValidationException|InvoiceRuleException) {
            return null;
        }
    }

    public function render(ProductLookup $lookup, AccountService $accounts, RetailerService $retailers, InvoiceService $svc, RetailerBalance $balance): View
    {
        $this->authorize($this->ability());
        $preview = $this->previewOrNull($svc);
        $bal = ctype_digit($this->retailerId) ? ($balance->for([(int) $this->retailerId])[(int) $this->retailerId] ?? null) : null;

        // Fallback totals while the service cannot preview (no retailer yet or a field is still invalid).
        $lines = [];
        $sub = '0.00';
        foreach ($this->rows as $i => $r) {
            $q = $this->num($r['quantity']);
            $p = $this->num($r['unit_price']);
            $d = $this->num($r['discount']) ?: '0';
            $l = $this->isAmount($q, 3) && $this->isAmount($p) && $this->isAmount($d) ? bcsub(bcmul($q, $p, 2), $d, 2) : '0.00';
            $lines[$i] = $preview ? ($preview->rows[$i]['line_total'] ?? $l) : $l;
            $sub = bcadd($sub, bcmul($this->isAmount($q, 3) && $this->isAmount($p) ? $q : '0', $this->isAmount($p) ? $p : '0', 2), 2);
        }

        $canPay = app(PaymentRecorder::class)->isAvailable();
        $paid = $this->num($this->paidNow);
        $paid = $canPay && $this->isAmount($paid) ? $paid : '0';

        $anyShort = false;
        if ($preview) {
            foreach ($preview->rows as $pr) {
                $anyShort = $anyShort || ! empty($pr['short']);
            }
        }

        return view($this->viewName(), [
            'retailers' => trim($this->retailerSearch) === '' ? collect() : $retailers->picker(trim($this->retailerSearch), 8),
            'found' => trim($this->productSearch) === '' ? collect() : $lookup->search($this->productSearch, 8),
            'accountList' => $canPay ? $accounts->list(['active' => true]) : collect(),
            'canPay' => $canPay,
            'canChangePrice' => $this->canChangePrice(),
            'preview' => $preview,
            'bal' => $bal,
            'lines' => $lines,
            'subtotal' => $preview?->subtotal ?? $sub,
            'discountTotal' => $preview?->discountTotal ?? '0.00',
            'vatTotal' => $preview?->vatTotal ?? '0.00',
            'vatIncluded' => (bool) $preview?->vatIncluded,
            'total' => $preview?->total ?? $sub,
            'paidShown' => $preview?->paid ?? $paid,
            'dueAfter' => $preview?->dueAfter ?? ($bal ? bcsub(bcadd($bal['due'], $sub, 2), $paid, 2) : null),
            'overLimit' => $preview ? $preview->overLimit : ($bal['over_limit'] ?? false),
            'anyShort' => $anyShort,
            'approval' => $this->approvalId ? app(CreditApprovalService::class)->own($this->approvalId, auth()->user()) : null,
        ])->extends('layouts.app')->layoutData(['title' => $this->pageTitle()]);
    }
}
