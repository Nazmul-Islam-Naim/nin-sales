<?php

namespace App\Domain\Cheques;

// spec: 033-mobile-banking-and-cheques

use App\Domain\Payments\PaymentData;
use App\Domain\Payments\PaymentService;
use App\Domain\Purchases\SupplierPaymentService;
use App\Models\Account;
use App\Models\Cheque;
use App\Models\Retailer;
use App\Models\Supplier;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** A cheque is only paper until it clears: clearing makes a normal payment, and that payment moves the due and the balance. */
class ChequeService
{
    public function __construct(private AuditService $audit, private PaymentService $payments, private SupplierPaymentService $supplierPayments) {}

    /** The permission for an action (view, create, reverse) on one direction. */
    public static function ability(string $direction, string $action): string
    {
        return ($direction === 'received' ? 'payment.' : 'supplier_payment.').$action;
    }

    /** @return list<string> directions this user may see */
    public static function visible(?User $u): array
    {
        return array_values(array_filter(Cheque::DIRECTIONS, fn (string $d) => $u && Gate::forUser($u)->allows(self::ability($d, 'view'))));
    }

    /** @param array{direction:string, party_id:int, amount:string, cheque_no:string, bank_name:string, cheque_date:string, account_id?:?int, note?:?string, token?:?string} $data */
    public function create(array $data, User $by): Cheque
    {
        $direction = in_array($data['direction'], Cheque::DIRECTIONS, true) ? $data['direction'] : throw ValidationException::withMessages(['direction' => __('cheques.errors.direction')]);
        $received = $direction === 'received';
        Gate::forUser($by)->authorize(self::ability($direction, 'create'));
        $token = ($data['token'] ?? null) ?: null;
        if ($token && ($existing = Cheque::where('idempotency_token', $token)->first())) {
            return $existing; // double submit
        }

        $d = ['amount' => trim($data['amount']), 'cheque_no' => mb_strtoupper((string) preg_replace('/\s+/u', '', $data['cheque_no'])), 'bank_name' => trim($data['bank_name']),
            'cheque_date' => trim($data['cheque_date']), 'note' => trim((string) ($data['note'] ?? '')) ?: null];

        return DB::transaction(function () use ($data, $d, $direction, $received, $token, $by): Cheque {
            $party = ($received ? Retailer::query() : Supplier::where('is_active', true))->whereKey($data['party_id'])->lockForUpdate()->first(); // the same cheque typed twice at once waits here
            if (! $party) {
                throw ValidationException::withMessages(['party_id' => __($received ? 'payments.errors.retailer_missing' : 'purchases.errors.supplier_inactive')]);
            }
            if ($token && ($existing = Cheque::where('idempotency_token', $token)->lockForUpdate()->first())) {
                return $existing;
            }
            if (! $received) {
                $d['bank_name'] = ''; // our own cheque: the bank is the account's
                $account = $this->bank($data['account_id'] ?? null);
                $d['account_id'] = $account->id;
                $d['bank_name'] = $account->bank_name ?: $account->name;
            }
            Validator::make($d, [
                'amount' => ['required', 'regex:/^\d{1,12}(\.\d{1,2})?$/', 'numeric', 'gt:0'],
                'cheque_no' => ['required', 'string', 'max:30'],
                'bank_name' => ['required', 'string', 'max:100'],
                'cheque_date' => ['required', 'date_format:Y-m-d', 'after:'.today()->subYear()->toDateString(), 'before:'.today()->addYears(2)->toDateString()],
                'note' => ['nullable', 'string', 'max:255'],
            ], ['amount.*' => __('payments.errors.amount_invalid'), 'cheque_date.required' => __('payments.errors.date_invalid'), 'cheque_date.date_format' => __('payments.errors.date_invalid'),
                'cheque_date.after' => __('cheques.errors.date_range'), 'cheque_date.before' => __('cheques.errors.date_range')],
                ['cheque_no' => __('cheques.cheque_no'), 'bank_name' => __('cheques.bank_name'), 'note' => __('cheques.note')])->validate();

            $column = $received ? 'retailer_id' : 'supplier_id';
            $twin = Cheque::where('direction', $direction)->where('cheque_no', $d['cheque_no'])->whereIn('status', ['pending', 'cleared'])
                ->where(fn ($q) => $received ? $q->where('retailer_id', $party->id)->whereRaw('lower(bank_name) = ?', [mb_strtolower($d['bank_name'])]) : $q->where('account_id', $d['account_id']))
                ->lockForUpdate()->exists();
            if ($twin) {
                throw ValidationException::withMessages(['cheque_no' => __('cheques.errors.duplicate')]);
            }

            return Cheque::create($d + ['direction' => $direction, $column => $party->id, 'status' => 'pending', 'created_by' => $by->id, 'idempotency_token' => $token]);
        });
    }

    /** The bank paid: the only step that touches a due or a balance. */
    public function clear(int $id, int $accountId, string $date, User $by): Cheque
    {
        return $this->change($id, 'create', ['pending'], $by, AuditAction::CHEQUE_CLEARED, function (Cheque $c) use ($accountId, $date, $by): array {
            $date = trim($date);
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
                throw ValidationException::withMessages(['date' => __('payments.errors.date_invalid')]);
            }
            if ($date > today()->toDateString()) {
                throw ValidationException::withMessages(['date' => __('payments.errors.future_date')]);
            }
            if ($date < $c->cheque_date->toDateString()) {
                throw ValidationException::withMessages(['date' => __('cheques.errors.before_cheque_date')]);
            }
            $account = $this->bank($accountId);
            $note = mb_substr(__('cheques.payment_note', ['bank' => $c->bank_name]), 0, 255);
            if ($c->isReceived()) {
                $p = $this->payments->collect(new PaymentData(
                    retailerId: $c->retailer_id, amount: $c->amount, accountId: $account->id, paidOn: $date, note: $note, confirmAdvance: true, reference: $c->cheque_no,
                ), $by);
                $link = ['payment_id' => $p->id];
            } else {
                // store(), not create(): the bank has already paid, so a supplier made inactive since then must not stop the entry.
                $p = $this->supplierPayments->store($c->supplier_id, $c->amount, $account->id, $date, null, $note, $by, $c->cheque_no);
                $link = ['supplier_payment_id' => $p->id];
            }

            return $link + ['status' => 'cleared', 'account_id' => $account->id, 'cleared_on' => $date, 'reason' => null];
        });
    }

    /** Also for a cheque already marked cleared: its payment is reversed with it. */
    public function bounce(int $id, string $reason, User $by): Cheque
    {
        $reason = $this->reason($reason);

        return $this->change($id, 'create', ['pending', 'cleared'], $by, AuditAction::CHEQUE_BOUNCED, function (Cheque $c) use ($reason, $by): array {
            if ($c->status === 'cleared') {
                Gate::forUser($by)->authorize(self::ability($c->direction, 'reverse'));
                $c->isReceived() ? $this->payments->reverseNow($c->payment, $reason, $by) : $this->supplierPayments->reverseNow($c->supplierPayment, $reason, $by);
            }

            return ['status' => 'bounced', 'cleared_on' => null, 'reason' => $reason];
        }, $reason);
    }

    public function cancel(int $id, string $reason, User $by): Cheque
    {
        $reason = $this->reason($reason);

        return $this->change($id, 'create', ['pending', 'bounced'], $by, AuditAction::CHEQUE_CANCELLED, fn (): array => ['status' => 'cancelled', 'reason' => $reason], $reason);
    }

    /** A bounced cheque goes to the bank again. */
    public function depositAgain(int $id, User $by): Cheque
    {
        return $this->change($id, 'create', ['bounced'], $by, AuditAction::CHEQUE_REDEPOSITED, fn (): array => ['status' => 'pending', 'reason' => null]);
    }

    /** filters: direction, state (Cheque::STATES or ''), q. */
    public function search(array $filters, User $by, int $perPage = 25): LengthAwarePaginator
    {
        $direction = $filters['direction'];
        Gate::forUser($by)->authorize(self::ability($direction, 'view'));
        $state = $filters['state'] ?? '';
        $q = trim((string) ($filters['q'] ?? ''));
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%';
        $has = fn (Builder $w, array $cols) => $w->where(function (Builder $x) use ($cols, $like): void {
            foreach ($cols as $c) {
                $x->orWhereRaw("$c like ? escape '!'", [$like]);
            }
        });

        return Cheque::with(['retailer:id,code,shop_name,deleted_at', 'supplier:id,code,name,deleted_at', 'account:id,name,deleted_at', 'payment:id,payment_no', 'supplierPayment:id,payment_no', 'decider:id,name', 'creator:id,name'])
            ->where('direction', $direction)
            ->when($state === 'due', fn ($w) => $w->where('status', 'pending')->whereDate('cheque_date', '<=', today()))
            ->when($state !== '' && $state !== 'due', fn ($w) => $w->where('status', $state))
            ->when($q !== '', fn ($w) => $w->where(fn (Builder $x) => $x->whereRaw("cheque_no like ? escape '!'", [$like])
                ->orWhereHas($direction === 'received' ? 'retailer' : 'supplier', fn (Builder $p) => $has($p, $direction === 'received' ? ['shop_name', 'code'] : ['name', 'code']))))
            ->when(in_array($state, ['pending', 'due'], true), fn ($w) => $w->orderBy('cheque_date')->orderBy('id'), fn ($w) => $w->orderByDesc('id'))
            ->paginate($perPage);
    }

    /** @return array{count:int, amount:string, due_count:int, due_amount:string} */
    public function pendingTotals(string $direction, User $by): array
    {
        Gate::forUser($by)->authorize(self::ability($direction, 'view'));
        $sum = fn (Builder $q) => $q->where('direction', $direction)->where('status', 'pending')->selectRaw('count(*) as n, coalesce(sum(amount), 0) as t')->toBase()->first();
        $all = $sum(Cheque::query());
        $due = $sum(Cheque::whereDate('cheque_date', '<=', today()));

        return ['count' => (int) $all->n, 'amount' => bcadd((string) $all->t, '0', 2), 'due_count' => (int) $due->n, 'due_amount' => bcadd((string) $due->t, '0', 2)];
    }

    /** @return array{count:int, amount:string} cheques in hand for one shop or supplier */
    public static function pendingFor(string $direction, int $partyId): array
    {
        $r = Cheque::where('direction', $direction)->where($direction === 'received' ? 'retailer_id' : 'supplier_id', $partyId)->where('status', 'pending')
            ->selectRaw('count(*) as n, coalesce(sum(amount), 0) as t')->toBase()->first();

        return ['count' => (int) $r->n, 'amount' => bcadd((string) $r->t, '0', 2)];
    }

    /** Menu badge: waiting cheques whose date has come. */
    public static function dueCount(): int
    {
        return Cheque::whereIn('direction', self::visible(auth()->user()))->where('status', 'pending')->whereDate('cheque_date', '<=', today())->count();
    }

    /** @param list<string> $from */
    private function change(int $id, string $action, array $from, User $by, string $event, callable $work, ?string $reason = null): Cheque
    {
        return DB::transaction(function () use ($id, $action, $from, $by, $event, $work, $reason): Cheque {
            $c = Cheque::lockForUpdate()->findOrFail($id);
            Gate::forUser($by)->authorize(self::ability($c->direction, $action));
            if (! in_array($c->status, $from, true)) {
                throw new ChequeRuleException('cheques.errors.state_changed');
            }
            $before = $c->status;
            $c->update($work($c) + ['decided_by' => $by->id, 'decided_at' => now()]);
            $this->audit->record($event, $c, ['status' => $before], ['status' => $c->status, 'cheque_no' => $c->cheque_no, 'amount' => $c->amount, 'party' => $c->partyName()], $reason);

            return $c;
        });
    }

    private function bank(?int $id): Account
    {
        $a = $id ? Account::find($id) : null;
        if (! $a || ! $a->is_active || $a->type !== 'bank') {
            throw ValidationException::withMessages(['account_id' => __('cheques.errors.bank_only')]);
        }

        return $a;
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:255']], ['reason.required' => __('payments.errors.reason_required')], ['reason' => __('payments.fields.reason')])->validate();

        return $reason;
    }
}
