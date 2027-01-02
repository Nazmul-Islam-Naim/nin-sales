<?php

namespace App\Domain\Shop;

use App\Domain\Credit\CreditPolicy;
use App\Domain\Invoices\InvoiceData;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Quotations\QuotationRuleException;
use App\Domain\Retailers\RetailerService;
use App\Models\Invoice;
use App\Models\Retailer;
use App\Models\User;
use App\Models\WebsiteRequest;
use App\Support\AuditAction;
use App\Support\AuditService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

// spec: 030-inbox-and-quotation
/** Staff side of the website requests. */
class RequestInbox
{
    public function __construct(private InvoiceService $invoices, private AuditService $audit, private CreditPolicy $credit) {}

    /** filters: q (name, phone, shop, reference), status, type */
    public function search(array $filters, User $by, int $perPage = 25): LengthAwarePaginator
    {
        $this->authorize($by);
        $term = trim((string) ($filters['q'] ?? ''));
        $like = '%'.addcslashes($term, '\\%_').'%';
        $phone = preg_match('/[a-z]/i', $term) ? '' : RetailerService::normalizePhone($term); // a digit inside a reference is not a phone number

        return WebsiteRequest::withCount('items')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->whereLike('name', $like)->orWhereLike('shop_name', $like)->orWhereLike('reference', $like)
                ->when($phone !== '', fn ($p) => $p->orWhereLike('phone', "%$phone%"))))
            ->when($filters['status'] ?? '', fn ($q, $s) => $q->where('status', $s))
            ->when($filters['type'] ?? '', fn ($q, $t) => $q->where('type', $t))
            ->orderByDesc('id')->paginate($perPage);
    }

    /** @return array<string, int> status => how many */
    public function counts(): array
    {
        return WebsiteRequest::groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
    }

    public static function newCount(): int
    {
        return WebsiteRequest::where('status', 'new')->count();
    }

    public function find(int $id, User $by): WebsiteRequest
    {
        $this->authorize($by);

        return WebsiteRequest::with(['items', 'retailer', 'invoice:id,invoice_no,status', 'handler:id,name', 'quotations:id,website_request_id,quotation_no,status,valid_until,total'])->findOrFail($id);
    }

    /** The linked retailer, else the active one with the same phone number. */
    public function retailerFor(WebsiteRequest $r): ?Retailer
    {
        return $r->retailer ?? Retailer::where('phone', $r->phone)->where('is_active', true)->first();
    }

    public function linkRetailer(WebsiteRequest $r, int $retailerId, User $by): void
    {
        $this->authorize($by);
        $retailer = Retailer::where('is_active', true)->findOrFail($retailerId);
        $r->update(['retailer_id' => $retailer->id]);
    }

    public function update(WebsiteRequest $r, string $status, ?string $note, User $by): void
    {
        $this->authorize($by);
        $v = Validator::make(['status' => $status, 'staff_note' => trim((string) $note) ?: null], [
            'status' => ['required', Rule::in(WebsiteRequest::STATUSES)], 'staff_note' => ['nullable', 'string', 'max:1000'],
        ], [], ['status' => __('inbox.status_label'), 'staff_note' => __('inbox.staff_note')])->validate();

        DB::transaction(function () use ($r, $v, $by): void {
            $fresh = WebsiteRequest::lockForUpdate()->findOrFail($r->id);
            if ($v['status'] !== $fresh->status && $fresh->isOrdered()) {
                throw new QuotationRuleException('inbox.errors.has_invoice');
            }
            $this->save($fresh, $v, $by);
        });
    }

    public function toOrder(int $requestId, InvoiceData $d, User $by): Invoice
    {
        $this->authorize($by); // before the transaction: the lock must be its first read, or a parallel click sees old data
        $this->credit->mode();

        return DB::transaction(function () use ($requestId, $d, $by): Invoice {
            $this->credit->lock($d->retailerId);
            $r = WebsiteRequest::lockForUpdate()->findOrFail($requestId);
            if ($r->invoice && $d->token && $r->invoice->idempotency_token === $d->token) {
                return $r->invoice; // double submit
            }
            $this->assertUsable($r);
            $invoice = $this->invoices->create($d, $by);
            $this->ordered($r, $invoice, $by);

            return $invoice;
        });
    }

    /** Call inside a transaction. */
    public function lockForUse(int $id, User $by): WebsiteRequest
    {
        $this->authorize($by);
        $r = WebsiteRequest::lockForUpdate()->findOrFail($id);
        $this->assertUsable($r);

        return $r;
    }

    public function quoted(WebsiteRequest $r, Retailer $retailer, User $by): void
    {
        $this->save($r, ['retailer_id' => $retailer->id, 'status' => $r->status === 'new' ? 'contacted' : $r->status], $by);
    }

    public function ordered(WebsiteRequest $r, Invoice $invoice, User $by): void
    {
        $this->save($r, ['retailer_id' => $invoice->retailer_id, 'invoice_id' => $invoice->id, 'status' => 'done'], $by);
    }

    private function assertUsable(WebsiteRequest $r): void
    {
        if (! $r->canBeUsed()) {
            throw new QuotationRuleException($r->status === 'cancelled' ? 'inbox.errors.cancelled' : 'inbox.errors.already_done');
        }
    }

    private function save(WebsiteRequest $r, array $values, User $by): void
    {
        $before = $r->only(['status', 'staff_note']);
        $r->fill($values);
        if (! $r->isDirty()) {
            return;
        }
        $r->fill(['handled_by' => $by->id, 'handled_at' => now()])->save();
        $after = array_diff_assoc($r->only(['status', 'staff_note']), $before);
        if ($after) {
            $this->audit->record(AuditAction::WEBSITE_REQUEST_UPDATED, $r, array_intersect_key($before, $after), $after + ['reference' => $r->reference]);
        }
    }

    private function authorize(User $by): void
    {
        Gate::forUser($by)->authorize('inbox.manage');
    }
}
