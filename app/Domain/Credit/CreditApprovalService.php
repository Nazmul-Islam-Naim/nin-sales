<?php

namespace App\Domain\Credit;

use App\Domain\Invoices\InvoicePreview;
use App\Domain\Invoices\InvoiceRuleException;
use App\Models\CreditApproval;
use App\Models\Invoice;
use App\Models\Retailer;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

// spec: 031-credit-approval
class CreditApprovalService
{
    public function __construct(private AuditService $audit) {}

    /** $p comes from InvoiceService::preview, never from the browser. The same figures again return the waiting request. */
    public function request(int $retailerId, InvoicePreview $p, ?string $note, User $by): CreditApproval
    {
        Gate::forUser($by)->authorize('invoice.create');
        if ($p->creditRule !== 'approval') {
            throw new InvoiceRuleException('credit.errors.not_needed');
        }
        $note = trim((string) $note) ?: null;
        Validator::make(['note' => $note], ['note' => ['nullable', 'string', 'max:255']], [], ['note' => __('credit.note')])->validate();
        $figures = ['total' => $p->total, 'credit_amount' => $p->creditAmount(), 'due_before' => $p->dueBefore, 'credit_limit' => $p->creditLimit, 'due_after' => $p->dueAfter];

        return DB::transaction(function () use ($retailerId, $figures, $note, $by): CreditApproval {
            Retailer::whereKey($retailerId)->lockForUpdate()->value('id'); // a double click waits here
            $open = $this->open($retailerId, $by)->get();
            $same = $open->first(fn (CreditApproval $a) => $a->status === 'pending' && $a->note === $note && $a->only(array_keys($figures)) === $figures);
            if ($same) {
                return $same;
            }
            $open->each->update(['status' => 'cancelled']); // the manager never decides on figures that changed meanwhile

            return CreditApproval::create($figures + ['retailer_id' => $retailerId, 'requested_by' => $by->id, 'note' => $note, 'status' => 'pending', 'valid_on' => today()->toDateString()]);
        });
    }

    public function approve(int $id, User $by): void
    {
        $this->decide($id, 'approved', null, $by);
    }

    public function reject(int $id, string $reason, User $by): void
    {
        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:255']], [], ['reason' => __('credit.reason')])->validate();
        $this->decide($id, 'rejected', $reason, $by);
    }

    /** An approval this sale fits in, or null. */
    public function usable(int $retailerId, InvoicePreview $p, User $by): ?CreditApproval
    {
        return $this->fitting($retailerId, $p->creditAmount(), $p->dueAfter, $by)->first();
    }

    /** Takes the approval for one sale. Call inside the sale's transaction, then markUsed(). */
    public function claim(int $retailerId, string $creditAmount, string $dueAfter, User $by): ?CreditApproval
    {
        return $this->fitting($retailerId, $creditAmount, $dueAfter, $by)->lockForUpdate()->first();
    }

    public function markUsed(CreditApproval $a, Invoice $i): void
    {
        $a->update(['status' => 'used', 'invoice_id' => $i->id]);
    }

    /** The requester's own request, for the waiting screen. */
    public function own(int $id, User $by): ?CreditApproval
    {
        return CreditApproval::where('requested_by', $by->id)->find($id);
    }

    public static function pendingCount(): int
    {
        return CreditApproval::where('status', 'pending')->whereDate('valid_on', today())->count();
    }

    /** Approvers see every request, others their own. */
    public function search(string $state, User $by, int $perPage = 20): LengthAwarePaginator
    {
        $all = Gate::forUser($by)->allows('credit.approve');
        $all || Gate::forUser($by)->authorize('invoice.create');
        $today = today()->toDateString();

        return CreditApproval::with(['retailer:id,code,shop_name,deleted_at', 'requester:id,name', 'decider:id,name', 'invoice:id,invoice_no'])
            ->unless($all, fn ($q) => $q->where('requested_by', $by->id))
            ->when($state !== '', fn ($q) => match ($state) {
                'pending', 'approved' => $q->where('status', $state)->whereDate('valid_on', '>=', $today),
                'expired' => $q->whereIn('status', ['pending', 'approved'])->whereDate('valid_on', '<', $today),
                default => $q->where('status', $state),
            })
            ->orderByDesc('id')->paginate($perPage);
    }

    private function decide(int $id, string $status, ?string $reason, User $by): void
    {
        Gate::forUser($by)->authorize('credit.approve');
        DB::transaction(function () use ($id, $status, $reason, $by): void {
            $a = CreditApproval::lockForUpdate()->findOrFail($id);
            if ($a->state() !== 'pending') {
                throw new InvoiceRuleException('credit.errors.not_pending');
            }
            $a->update(['status' => $status, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $reason]);
            $this->audit->record($status === 'approved' ? AuditAction::CREDIT_APPROVED : AuditAction::CREDIT_REJECTED, $a, ['status' => 'pending'],
                ['status' => $status, 'retailer_id' => $a->retailer_id, 'credit_amount' => $a->credit_amount, 'due_after' => $a->due_after], $reason);
        });
    }

    private function open(int $retailerId, User $by): Builder
    {
        return CreditApproval::where('requested_by', $by->id)->where('retailer_id', $retailerId)->whereIn('status', ['pending', 'approved'])->whereDate('valid_on', today());
    }

    private function fitting(int $retailerId, string $creditAmount, string $dueAfter, User $by): Builder
    {
        return $this->open($retailerId, $by)->where('status', 'approved')->where('credit_amount', '>=', $creditAmount)->where('due_after', '>=', $dueAfter)->orderBy('id');
    }
}
