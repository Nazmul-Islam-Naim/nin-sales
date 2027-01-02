<?php

namespace App\Livewire\Pos;

// contract: 016-pos v2

use App\Domain\Credit\CreditApprovalNeeded;
use App\Domain\Credit\CreditApprovalService;
use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceRuleException;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Invoices\NeedsConfirmation;
use App\Domain\Invoices\PosLookup;
use App\Domain\Printing\PrinterProfileService;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Retailers\RetailerService;
use App\Domain\Vat\TaxSettings;
use App\Livewire\Invoices\UiHelpers;
use App\Models\Area;
use App\Models\CreditApproval;
use App\Models\Retailer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/** Counter billing. The cart lives in the browser (resources/js/pos.js); these methods hold no selling rules of their own. */
class Index extends Component
{
    use UiHelpers;

    /** Idempotency token for the first cart; later carts use `next_token` from save(). */
    public string $token = '';

    public function mount(): void
    {
        $this->guard();
        $this->token = (string) Str::uuid();
    }

    /** @return list<array<string, mixed>> */
    #[Renderless]
    public function lookup(string $term, PosLookup $lookup): array
    {
        $this->guard();

        return $lookup->search($term);
    }

    /** @return list<array<string, mixed>> */
    #[Renderless]
    public function refreshUnits(array $unitIds, PosLookup $lookup): array
    {
        $this->guard();

        return $lookup->units(array_map('intval', array_filter($unitIds, 'is_numeric')));
    }

    /** @return list<array{id:int,code:string,shop_name:string,phone:string}> */
    #[Renderless]
    public function retailers(string $term, RetailerService $retailers): array
    {
        $this->guard();

        return trim($term) === '' ? [] : $retailers->picker(trim($term), 8)
            ->map(fn ($r) => $r->only(['id', 'code', 'shop_name', 'phone']))->all();
    }

    /** @return array{id:int,name:string,due:string,limit:string,available:string}|null */
    #[Renderless]
    public function retailerInfo(int $id): ?array
    {
        $this->guard();

        return $this->info($id);
    }

    /** @return array{ok:bool, retailer?:array<string, mixed>, errors?:array<string, string>} */
    #[Renderless]
    public function quickAdd(array $data, RetailerService $retailers): array
    {
        $this->guard();
        $clean = array_filter(array_intersect_key($data, ['shop_name' => 1, 'phone' => 1, 'area_id' => 1]), 'is_scalar');
        try {
            $r = $retailers->create(array_map('strval', $clean), auth()->user());
        } catch (ValidationException $e) {
            return ['ok' => false, 'errors' => array_map(fn ($m) => (string) $m[0], $e->errors())];
        }

        return ['ok' => true, 'retailer' => $this->info($r->id)];
    }

    /** @return array<string, mixed> see contract 016, `save` results */
    #[Renderless]
    public function save(array $cart, InvoiceService $svc): array
    {
        $this->guard();
        try {
            $data = $this->data($cart, $svc);
            if (! $data) {
                return $this->failed(['received' => __('invoices.errors.paid_invalid')]);
            }
            $inv = $svc->create($data, auth()->user());
        } catch (CreditApprovalNeeded $e) {
            return ['status' => 'approval', 'message' => __($e->getMessage())];
        } catch (NeedsConfirmation $e) {
            return ['status' => 'confirm', 'message' => __($e->getMessage())];
        } catch (ValidationException $e) {
            return $this->failed(array_map(fn ($m) => (string) $m[0], $e->errors()));
        } catch (InvoiceRuleException $e) {
            return ['status' => 'error', 'message' => $this->ruleText($e), 'errors' => []];
        } catch (AuthorizationException) {
            return ['status' => 'error', 'message' => __('invoices.errors.forbidden'), 'errors' => []];
        }

        return [
            'status' => 'ok',
            'invoice_id' => $inv->id,
            'invoice_no' => $inv->invoice_no,
            'print_url' => auth()->user()->can('invoice.print') ? route('invoices.print', $inv->id) : null,
            'next_token' => (string) Str::uuid(),
        ];
    }

    /** Asks a manager to let this cart pass the credit limit (spec 031). The figures are worked out here, not taken from the browser. */
    #[Renderless]
    public function askApproval(array $cart, string $note, InvoiceService $svc, CreditApprovalService $approvals): array
    {
        $this->guard();
        try {
            $data = $this->data($cart, $svc);
            if (! $data) {
                return $this->failed(['received' => __('invoices.errors.paid_invalid')]);
            }

            return ['status' => 'ok', 'approval' => $this->approvalInfo($approvals->request($data->retailerId, $svc->preview($data, auth()->user()), $note, auth()->user()))];
        } catch (ValidationException $e) {
            return $this->failed(array_map(fn ($m) => (string) $m[0], $e->errors()));
        } catch (InvoiceRuleException $e) {
            return ['status' => 'error', 'message' => $this->ruleText($e), 'errors' => []];
        }
    }

    /** @return array{id:int,state:string,reason:string}|null */
    #[Renderless]
    public function approvalStatus(int $id, CreditApprovalService $approvals): ?array
    {
        $this->guard();
        $a = $approvals->own($id, auth()->user());

        return $a ? $this->approvalInfo($a) : null;
    }

    private function approvalInfo(CreditApproval $a): array
    {
        return ['id' => $a->id, 'state' => $a->state(), 'reason' => (string) $a->decision_note];
    }

    /** The cart as the service wants it, or null when the received amount is not a number. */
    private function data(array $cart, InvoiceService $svc): ?InvoiceData
    {
        $text = fn (mixed $v): string => is_scalar($v) ? $this->num((string) $v) : '';

        $items = [];
        foreach (is_array($cart['items'] ?? null) ? $cart['items'] : [] as $i) {
            $items[] = [
                'product_unit_id' => (int) $text($i['unit_id'] ?? ''),
                'quantity' => $text($i['quantity'] ?? ''),
                'unit_price' => $text($i['unit_price'] ?? ''),
                'discount_amount' => $text($i['discount'] ?? '') ?: '0',
            ];
        }
        $discount = $text($cart['discount_value'] ?? '') ?: '0';
        $type = in_array($cart['discount_type'] ?? null, ['amount', 'percent'], true) ? $cart['discount_type'] : null;
        $received = $text($cart['received'] ?? '') ?: '0';
        if (! $this->isAmount($received)) {
            return null;
        }

        $data = fn (string $paid) => new InvoiceData(
            retailerId: (int) $text($cart['retailer_id'] ?? ''),
            date: now()->toDateString(),
            items: $items,
            // an unparsable value still reaches the service, which rejects it
            discountType: $discount === '0' ? null : $type,
            discountValue: $discount,
            paidAmount: $paid,
            token: $text($cart['token'] ?? '') ?: null,
            confirmedOverLimit: (bool) ($cart['confirmed'] ?? false),
            source: 'pos',
        );

        // Change is never recorded as payment.
        $total = $svc->preview($data('0'), auth()->user())->total;

        return $data(bccomp($received, $total, 2) > 0 ? $total : $received);
    }

    public function render(PrinterProfileService $profiles, TaxSettings $tax): View
    {
        $this->guard();
        $user = auth()->user();

        return view('livewire.pos.index', [
            'vatIncluded' => $tax->pricesIncludeVat(),
            'canPrice' => $user->can('invoice.change_price'),
            'canQuickAdd' => $user->can('retailer.update'),
            'profiles' => $user->can('invoice.print') ? $profiles->all() : collect(),
            'areas' => $user->can('retailer.update') ? Area::orderBy('name')->get(['id', 'name']) : collect(),
        ])->extends('layouts.app')->layoutData(['title' => __('pos.title')]);
    }

    private function guard(): void
    {
        $this->authorize('pos.use');
        $this->authorize('invoice.create');
    }

    /** @return array{id:int,name:string,due:string,limit:string,available:string}|null */
    private function info(int $id): ?array
    {
        $r = Retailer::find($id);
        if (! $r || ! $r->is_active) {
            return null;
        }
        $b = app(RetailerBalance::class)->for([$r->id])[$r->id];

        return ['id' => $r->id, 'name' => $r->shop_name.' ('.$r->code.')', 'due' => $b['due'], 'limit' => $b['credit_limit'], 'available' => $b['available_credit']];
    }

    /** @param array<string, string> $errors */
    private function failed(array $errors): array
    {
        return ['status' => 'error', 'message' => __('invoices.errors.save_failed'), 'errors' => $errors];
    }
}
