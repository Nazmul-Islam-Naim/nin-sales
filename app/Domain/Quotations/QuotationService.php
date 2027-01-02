<?php

namespace App\Domain\Quotations;

use App\Domain\Credit\CreditPolicy;
use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Invoices\NumberAllocator;
use App\Domain\Shop\RequestInbox;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

// spec: 030-inbox-and-quotation
/** A price offer. It changes no stock, due or money until it becomes an invoice. */
class QuotationService
{
    public const VALID_DAYS = 7;

    public function __construct(private InvoiceService $invoices, private RequestInbox $inbox, private AuditService $audit, private CreditPolicy $credit) {}

    public function create(InvoiceData $d, string $validUntil, ?int $requestId, User $by): Quotation
    {
        Gate::forUser($by)->authorize('quotation.create');
        if ($d->token && ($same = Quotation::where('idempotency_token', $d->token)->first())) {
            return $same; // double submit
        }
        $v = $this->invoices->calculate($d, $by);
        if (Validator::make(['d' => $validUntil], ['d' => ['required', 'date_format:Y-m-d']])->fails() || $validUntil < $d->date) {
            throw ValidationException::withMessages(['valid_until' => __('quotations.errors.valid_until')]);
        }

        try {
            return DB::transaction(function () use ($d, $v, $validUntil, $requestId, $by): Quotation {
                $request = $requestId ? $this->inbox->lockForUse($requestId, $by) : null;
                $q = Quotation::create([
                    'quotation_no' => 'QT-'.str_pad((string) NumberAllocator::next('quotation'), 6, '0', STR_PAD_LEFT),
                    'website_request_id' => $request?->id, 'retailer_id' => $v['retailer']->id, 'quotation_date' => $d->date, 'valid_until' => $validUntil,
                    'subtotal' => $v['subtotal'], 'discount_type' => $v['discount_type'], 'discount_value' => $v['discount_value'],
                    'discount_total' => $v['discount_total'], 'vat_total' => $v['vat_total'], 'prices_include_vat' => $v['vat_included'],
                    'total' => $v['total'], 'note' => trim((string) $d->note) ?: null, 'status' => 'open',
                    'idempotency_token' => $d->token ?: null, 'created_by' => $by->id,
                ]);
                $q->items()->createMany(array_map(fn (array $r) => [
                    'product_unit_id' => $r['unit']->id, 'quantity' => $r['quantity'], 'list_price' => $r['list_price'], 'unit_price' => $r['unit_price'],
                    'mrp' => $r['mrp'], 'discount_amount' => $r['discount'], 'vat_rate' => $r['vat_rate'], 'vat_amount' => $r['vat_amount'], 'line_total' => $r['line_total'],
                ], array_values($v['rows'])));
                $request && $this->inbox->quoted($request, $v['retailer'], $by);

                return $q;
            });
        } catch (UniqueConstraintViolationException $e) {
            return ($d->token ? Quotation::where('idempotency_token', $d->token)->first() : null) ?? throw $e; // lost the race to a parallel click
        }
    }

    public function cancel(Quotation $q, User $by): void
    {
        Gate::forUser($by)->authorize('quotation.create');
        DB::transaction(function () use ($q): void {
            $fresh = Quotation::lockForUpdate()->findOrFail($q->id);
            if ($fresh->status !== 'open') {
                throw new QuotationRuleException('quotations.errors.not_open');
            }
            $fresh->update(['status' => 'cancelled']);
            $this->audit->record(AuditAction::QUOTATION_CANCELLED, $fresh, ['status' => 'open'], ['status' => 'cancelled', 'quotation_no' => $fresh->quotation_no]);
        });
    }

    /** The invoice and the link are one transaction, and the row lock lets only one order through. */
    public function toOrder(int $quotationId, InvoiceData $d, User $by): Invoice
    {
        Gate::forUser($by)->authorize('quotation.view');

        $this->credit->mode(); // read before the transaction, see CreditPolicy::lock

        return DB::transaction(function () use ($quotationId, $d, $by): Invoice {
            $this->credit->lock($d->retailerId);
            $q = Quotation::lockForUpdate()->findOrFail($quotationId);
            if ($q->invoice && $d->token && $q->invoice->idempotency_token === $d->token) {
                return $q->invoice; // double submit
            }
            if (! $q->canBeOrdered()) {
                throw new QuotationRuleException($q->status === 'ordered' ? 'quotations.errors.already_ordered' : 'quotations.errors.not_open');
            }
            if ($d->retailerId !== $q->retailer_id) {
                throw new QuotationRuleException('quotations.errors.other_retailer');
            }
            $invoice = $this->invoices->create($d, $by);
            $q->update(['status' => 'ordered', 'invoice_id' => $invoice->id]);
            $q->request && $this->inbox->ordered($q->request, $invoice, $by);

            return $invoice;
        });
    }

    public function find(int $id, User $by): Quotation
    {
        Gate::forUser($by)->authorize('quotation.view');

        return Quotation::with([
            'retailer', 'creator:id,name', 'invoice:id,invoice_no,status', 'request:id,reference', 'items.unit',
            'items.unit.product' => fn ($q) => $q->withTrashed()->select(Product::PUBLIC_COLUMNS),
        ])->findOrFail($id);
    }

    /** filters: q (number or shop), state (open|expired|ordered|cancelled) */
    public function search(array $filters, User $by, int $perPage = 25): LengthAwarePaginator
    {
        Gate::forUser($by)->authorize('quotation.view');
        $like = '%'.addcslashes(trim((string) ($filters['q'] ?? '')), '\\%_').'%';
        $today = Carbon::today()->toDateString();

        return Quotation::with(['retailer:id,code,shop_name', 'invoice:id,invoice_no'])
            ->when($like !== '%%', fn ($q) => $q->where(fn ($w) => $w->whereLike('quotation_no', $like)->orWhereHas('retailer', fn ($r) => $r->whereLike('shop_name', $like))))
            ->when($filters['state'] ?? '', fn ($q, $state) => match ($state) {
                'open' => $q->where('status', 'open')->whereDate('valid_until', '>=', $today),
                'expired' => $q->where('status', 'open')->whereDate('valid_until', '<', $today),
                default => $q->where('status', $state),
            })
            ->orderByDesc('id')->paginate($perPage);
    }
}
