<?php

namespace App\Livewire\CreditNotes;

// contract: 014-retailer-return-credit-note v1

use App\Domain\CreditNotes\CreditNoteData;
use App\Domain\CreditNotes\CreditNoteRuleException;
use App\Domain\CreditNotes\CreditNoteService;
use App\Domain\Invoices\InvoiceService;
use App\Models\Invoice;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Form extends Component
{
    use UiHelpers;

    #[Locked]
    public int $invoiceId = 0;

    public string $invoiceNo = '';

    /** @var array<int|string,string> return quantity by invoice_item_id (sold unit) */
    public array $qty = [];

    /** @var array<int|string,string> restock|damage by invoice_item_id */
    public array $mode = [];

    public string $reason = '';

    public string $date = '';

    /** Idempotency token: same value on every retry of this form, renewed by "new return". */
    public string $token = '';

    /** Credit note number after a successful save (shows the done panel). */
    public string $savedNo = '';

    public function mount(): void
    {
        $this->authorize('credit_note.create');
        $this->resetForm();
        $pre = request()->query('invoice'); // "Return" button on the invoice page
        if (is_scalar($pre) && ctype_digit((string) $pre)) {
            $this->pickInvoice(fn (InvoiceService $s) => $s->find((int) $pre, auth()->user()));
        }
    }

    private function resetForm(): void
    {
        $this->date = now()->toDateString();
        $this->token = (string) Str::uuid();
        $this->qty = [];
        $this->mode = [];
        $this->reason = '';
        $this->savedNo = '';
    }

    public function newReturn(): void
    {
        $this->authorize('credit_note.create');
        $this->resetForm();
        $this->invoiceId = 0;
        $this->invoiceNo = '';
        $this->resetErrorBag();
    }

    public function findInvoice(): void
    {
        $this->authorize('credit_note.create');
        $this->resetErrorBag();
        $no = strtoupper(trim($this->invoiceNo));
        if ($no === '') {
            $this->addError('invoiceNo', __('credit_notes.errors.invoice_missing'));

            return;
        }
        $this->pickInvoice(fn (InvoiceService $s) => $s->findByNo($no, auth()->user()));
    }

    public function changeInvoice(): void
    {
        $this->authorize('credit_note.create');
        $this->invoiceId = 0;
        $this->qty = [];
        $this->mode = [];
        $this->resetErrorBag();
    }

    private function pickInvoice(\Closure $load): void
    {
        try {
            $inv = $load(app(InvoiceService::class));
        } catch (ModelNotFoundException) {
            $this->addError('invoiceNo', __('credit_notes.errors.invoice_not_found'));

            return;
        } catch (AuthorizationException) {
            $this->addError('invoiceNo', __('credit_notes.errors.forbidden'));

            return;
        }
        if ($inv->status === 'void') {
            $this->addError('invoiceNo', __('credit_notes.errors.invoice_void'));

            return;
        }
        $this->invoiceId = (int) $inv->id;
        $this->invoiceNo = $inv->invoice_no;
        $this->qty = [];
        $this->mode = [];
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
            $m = $this->mode[$id] ?? 'restock';
            $rows[] = ['invoice_item_id' => (int) $id, 'quantity' => $q, 'restock' => $m === 'damage' ? 'damage' : 'restock'];
        }

        return $rows;
    }

    public function save(CreditNoteService $svc): mixed
    {
        $this->authorize('credit_note.create');
        if ($this->savedNo !== '' || $this->invoiceId === 0) { // double click after success
            return null;
        }
        $this->resetErrorBag();
        $rows = $this->rows();
        foreach ($rows as $r) {
            if (! $this->isQty($r['quantity'])) {
                $this->addError('qty.'.$r['invoice_item_id'], __('credit_notes.errors.quantity_invalid'));
            }
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return null;
        }
        if ($rows === []) {
            $this->addError('form', __('credit_notes.errors.no_items'));

            return null;
        }
        try {
            $cn = $svc->create(new CreditNoteData(
                invoiceId: $this->invoiceId,
                items: $rows,
                reason: trim($this->reason) ?: null,
                date: $this->date ?: now()->toDateString(),
                idempotencyToken: $this->token,
            ), auth()->user());
        } catch (ValidationException $e) {
            $this->addServiceErrors($e);

            return null;
        } catch (AuthorizationException) {
            $this->addError('form', __('credit_notes.errors.forbidden'));

            return null;
        } catch (CreditNoteRuleException $e) {
            $this->addError('form', $this->ruleText($e));

            return null;
        }
        $this->savedNo = $cn->credit_note_no;

        return null;
    }

    public function render(CreditNoteService $svc, InvoiceService $invoices): View
    {
        $this->authorize('credit_note.create');
        $u = auth()->user();
        $inv = null;
        $returnable = [];
        $preview = null;
        if ($this->invoiceId && $this->savedNo === '') {
            $inv = $invoices->find($this->invoiceId, $u);
            $returnable = collect($svc->returnable($inv, $u))->keyBy('invoice_item_id')->all();
            $rows = array_values(array_filter($this->rows(), fn ($r) => $this->isQty($r['quantity'])));
            $preview = $rows ? $svc->preview($this->invoiceId, $rows, $u) : null;
            $preview['by'] = collect($preview['lines'] ?? [])->keyBy('invoice_item_id')->all();
        }

        return view('livewire.credit-notes.form', [
            'inv' => $inv,
            'returnable' => $returnable,
            'preview' => $preview && $preview['by'] ? $preview : null,
        ])->extends('layouts.app')->layoutData(['title' => __('credit_notes.title.create')]);
    }
}
