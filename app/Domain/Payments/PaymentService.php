<?php

namespace App\Domain\Payments;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Accounts\TransactionReference;
use App\Domain\Invoices\NumberAllocator;
use App\Domain\Retailers\RetailerBalance;
use App\Domain\Settings\SettingService;
use App\Models\Account;
use App\Models\Cheque;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Retailer;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Numeric;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** No update or delete method exists on purpose: a payment is created, then at most reversed. */
class PaymentService
{
    private const MONEY = '/^\d{1,12}(\.\d{1,2})?$/';

    public function __construct(
        private AuditService $audit,
        private RetailerBalance $balance,
        private AccountBalance $accounts,
        private SettingService $settings,
    ) {}

    /** $invoice is set only by InvoicePaymentRecorder: the invoice flow already authorized the user. */
    public function collect(PaymentData $d, User $by, ?Invoice $invoice = null): Payment
    {
        if (! $invoice) {
            Gate::forUser($by)->authorize('payment.create');
        }
        $token = $d->idempotencyToken ?: null;
        if ($token && ($existing = Payment::where('idempotency_token', $token)->first())) {
            return $existing; // double submit
        }

        $amount = trim($d->amount);
        $date = trim($d->paidOn) === '' ? now()->toDateString() : trim($d->paidOn);
        $note = ($n = trim((string) $d->note)) === '' ? null : $n;
        $err = [];
        if (! preg_match(self::MONEY, $amount)) {
            $err['amount'] = __('payments.errors.amount_invalid');
        } elseif (bccomp($amount, '0', 2) <= 0) {
            $err['amount'] = __('payments.errors.amount_invalid');
        }
        if (! $this->isDate($date)) {
            $err['paid_on'] = __('payments.errors.date_invalid');
        } elseif ($date > now()->toDateString()) {
            $err['paid_on'] = __('payments.errors.future_date');
        }
        if ($note !== null && mb_strlen($note) > 255) {
            $err['note'] = __('validation.max.string', ['attribute' => 'note', 'max' => Numeric::format(255)]);
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        $reference = TransactionReference::clean($d->reference);

        try {
            return DB::transaction(function () use ($d, $by, $invoice, $amount, $date, $note, $token, $reference) {
                $retailer = Retailer::find($d->retailerId);
                if (! $retailer) { // an inactive retailer is fine: they may still owe money
                    throw ValidationException::withMessages(['retailer_id' => __('payments.errors.retailer_missing')]);
                }
                $account = $d->accountId ? Account::find($d->accountId) : $this->cash();
                if (! $account || ! $account->is_active) {
                    throw ValidationException::withMessages(['account_id' => __('payments.errors.account_inactive')]);
                }

                TransactionReference::assertUnused($reference, $account, Payment::class);

                $amount = bcadd($amount, '0', 2);
                $due = $this->balance->for([$retailer->id])[$retailer->id]['due'] ?? '0.00';
                if (bccomp($amount, $due, 2) > 0 && ! $d->confirmAdvance) {
                    throw new AdvanceNeedsConfirmation($due, bcsub($due, $amount, 2), $amount);
                }

                $serial = NumberAllocator::next('payment'); // inside the transaction: a rollback gives the number back

                return Payment::create([
                    'payment_no' => 'PAY-'.str_pad((string) $serial, 6, '0', STR_PAD_LEFT), 'retailer_id' => $retailer->id,
                    'invoice_id' => $invoice?->id, 'amount' => $amount, 'account_id' => $account->id, 'paid_on' => $date,
                    'status' => 'active', 'note' => $note, 'reference' => $reference, 'created_by' => $by->id, 'idempotency_token' => $token,
                ]);
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($token && ($existing = Payment::where('idempotency_token', $token)->first())) {
                return $existing; // lost the race to a parallel click
            }
            throw $e;
        }
    }

    /**
     * Lenient numbers for the collection screen; never throws on bad input.
     *
     * @return array{due_before:string, due_after:string, exceeds_due:bool, old_date:bool, account_balance_after:string}
     */
    public function preview(int $retailerId, string $amount, ?int $accountId, ?string $paidOn, ?User $by = null): array
    {
        Gate::forUser($by ?? auth()->user())->authorize('payment.create');
        $amount = trim($amount);
        $amount = preg_match(self::MONEY, $amount) ? bcadd($amount, '0', 2) : '0.00';
        $due = $this->balance->for([$retailerId])[$retailerId]['due'] ?? '0.00';
        $accId = $accountId ?: $this->cash()?->id;
        $accBal = $accId ? ($this->accounts->for([$accId])[$accId]['balance'] ?? '0.00') : '0.00';
        $paidOn = trim((string) $paidOn);
        $old = $this->isDate($paidOn) && $paidOn < now()->subDays($this->settings->int('old_date_warning_days'))->toDateString();

        return [
            'due_before' => $due, 'due_after' => bcsub($due, $amount, 2), 'exceeds_due' => bccomp($amount, $due, 2) > 0,
            'old_date' => $old, 'account_balance_after' => bcadd($accBal, $amount, 2),
        ];
    }

    public function reverse(Payment $p, string $reason, User $by): Payment
    {
        Gate::forUser($by)->authorize('payment.reverse');
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('payments.errors.reason_required')]);
        }
        if (mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => __('validation.max.string', ['attribute' => __('validation.attributes.reason'), 'max' => Numeric::format(255)])]);
        }

        if (Cheque::where('payment_id', $p->id)->where('status', 'cleared')->exists()) {
            throw new PaymentRuleException('cheques.errors.use_register');
        }

        return DB::transaction(fn () => $this->reverseNow($p, $reason, $by));
    }

    /** No permission check: InvoicePaymentRecorder reverses the invoice's own payment when the invoice is voided. Caller holds the transaction. */
    public function reverseNow(Payment $p, string $reason, User $by): Payment
    {
        $fresh = Payment::lockForUpdate()->findOrFail($p->id);
        if ($fresh->status === 'reversed') {
            throw new PaymentRuleException('payments.errors.already_reversed');
        }
        $fresh->markReversed($reason, $by->id);
        $this->audit->record(
            AuditAction::PAYMENT_REVERSED, $fresh, ['status' => 'active'],
            ['status' => 'reversed', 'payment_no' => $fresh->payment_no, 'amount' => (string) $fresh->amount, 'retailer_id' => $fresh->retailer_id],
            $reason,
        );
        $p->setRawAttributes($fresh->getAttributes(), true);

        return $p;
    }

    /** filters: q (payment no or transaction number), retailer_id, account_id, status, from, to (inclusive). */
    public function search(array $filters, User $by, int $perPage = 50): LengthAwarePaginator
    {
        Gate::forUser($by)->authorize('payment.view');
        $q = trim((string) ($filters['q'] ?? ''));

        return Payment::with(['retailer:id,code,shop_name', 'account:id,name', 'invoice:id,invoice_no', 'creator:id,name'])
            ->when($q !== '', fn ($w) => $w->whereAny(['payment_no', 'reference'], 'like', '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q).'%'))
            ->when(! empty($filters['retailer_id']), fn ($w) => $w->where('retailer_id', $filters['retailer_id']))
            ->when(! empty($filters['account_id']), fn ($w) => $w->where('account_id', $filters['account_id']))
            ->when(in_array($filters['status'] ?? '', ['active', 'reversed'], true), fn ($w) => $w->where('status', $filters['status']))
            ->when(! empty($filters['from']), fn ($w) => $w->whereDate('paid_on', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($w) => $w->whereDate('paid_on', '<=', $filters['to']))
            ->orderByDesc('paid_on')->orderByDesc('id')->paginate($perPage);
    }

    public function find(int|string $idOrNo, User $by): Payment
    {
        Gate::forUser($by)->authorize('payment.view');
        $w = Payment::with(['retailer', 'account', 'invoice:id,invoice_no', 'creator:id,name', 'reverser:id,name']);

        return is_int($idOrNo) || ctype_digit($idOrNo) ? $w->findOrFail((int) $idOrNo) : $w->where('payment_no', $idOrNo)->firstOrFail();
    }

    private function cash(): ?Account
    {
        return Account::where('type', 'cash')->where('is_default', true)->first();
    }

    private function isDate(string $s): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && checkdate((int) substr($s, 5, 2), (int) substr($s, 8, 2), (int) substr($s, 0, 4));
    }
}
