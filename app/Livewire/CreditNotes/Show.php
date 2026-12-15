<?php

namespace App\Livewire\CreditNotes;

// contract: 014-retailer-return-credit-note v1

use App\Domain\CreditNotes\CreditNoteRuleException;
use App\Domain\CreditNotes\CreditNoteService;
use App\Domain\Retailers\RetailerBalance;
use App\Models\InvoiceItem;
use App\Models\Product;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    use UiHelpers;

    /** Resolved once from the route value (CN number or id); the number is what the service finds by. */
    #[Locked]
    public string $ref = '';

    public bool $voidOpen = false;

    public string $voidReason = '';

    public string $dialogError = '';

    /** Route value: model, credit note number (CN-000001) or id. */
    public function mount(mixed $credit_note = null): void
    {
        $this->authorize('credit_note.view');
        $this->ref = is_object($credit_note) ? (string) $credit_note->getKey() : (string) $credit_note;
        app(CreditNoteService::class)->find(ctype_digit($this->ref) ? (int) $this->ref : $this->ref, auth()->user()); // 404 when unknown
    }

    public function openVoid(): void
    {
        $this->authorize('credit_note.void');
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

    private function load(CreditNoteService $svc)
    {
        return $svc->find(ctype_digit($this->ref) ? (int) $this->ref : $this->ref, auth()->user());
    }

    public function confirmVoid(CreditNoteService $svc): void
    {
        $this->authorize('credit_note.void');
        $this->dialogError = '';
        $reason = trim($this->voidReason);
        if ($reason === '') {
            $this->dialogError = __('credit_notes.errors.reason_required');

            return;
        }
        if (mb_strlen($reason) > 255) {
            $this->dialogError = __('credit_notes.errors.reason_too_long');

            return;
        }
        try {
            $svc->void($this->load($svc), $reason, auth()->user());
        } catch (CreditNoteRuleException $e) {
            $this->dialogError = $this->ruleText($e);

            return;
        } catch (ValidationException $e) {
            $this->dialogError = __((string) collect($e->errors())->flatten()->first());

            return;
        } catch (AuthorizationException) {
            $this->dialogError = __('credit_notes.errors.forbidden');

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __('credit_notes.toast.voided'));
    }

    public function render(CreditNoteService $svc, RetailerBalance $balance): View
    {
        $this->authorize('credit_note.view');
        $u = auth()->user();
        $cn = $this->load($svc); // cost data is only present for product.view_cost (service rule)
        $itemIds = $cn->items->pluck('invoice_item_id');
        $src = InvoiceItem::select(InvoiceItem::PUBLIC_COLUMNS)->whereIn('id', $itemIds)
            ->with(['unit.product' => fn ($q) => $q->withTrashed()->select(Product::PUBLIC_COLUMNS)])->get()->keyBy('id');

        return view('livewire.credit-notes.show', [
            'cn' => $cn,
            'src' => $src,
            'invoiceNo' => $cn->invoice->invoice_no ?? '',
            'retailer' => $cn->retailer,
            'dueNow' => $balance->for([(int) $cn->retailer_id])[(int) $cn->retailer_id]['due'] ?? null,
            'showCost' => $u->can('product.view_cost'),
            'canVoid' => $u->can('credit_note.void') && $cn->status !== 'void',
        ])->extends('layouts.app')->layoutData(['title' => __('credit_notes.title.show')]);
    }
}
