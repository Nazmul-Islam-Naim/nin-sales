<?php

namespace App\Domain\Purchases;

use App\Domain\Accounts\TransactionReference;
use App\Domain\Suppliers\SupplierBalance;
use App\Models\Account;
use App\Models\Cheque;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Numeric;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** No update or delete method exists on purpose: a payment is created, then at most reversed. */
class SupplierPaymentService
{
    public function __construct(private AuditService $audit, private SupplierBalance $balance) {}

    public function create(int $supplierId, string $amount, int $accountId, string $date, ?int $purchaseId, ?string $note, User $by, ?string $reference = null): SupplierPayment
    {
        Gate::forUser($by)->authorize('supplier_payment.create');
        $amount = trim($amount);
        $note = ($note = trim((string) $note)) === '' ? null : $note;
        Validator::make(compact('amount', 'date', 'note'), [
            'amount' => ['required', 'regex:/^\d{1,12}(\.\d{1,2})?$/', fn ($a, $v, $fail) => bccomp((string) $v, '0', 2) > 0 ?: $fail(__('validation.gt.numeric', ['attribute' => $a, 'value' => 0]))],
            'date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $reference = TransactionReference::clean($reference);

        return DB::transaction(function () use ($supplierId, $amount, $accountId, $date, $purchaseId, $note, $by, $reference) {
            $supplier = Supplier::find($supplierId);
            if (! $supplier || ! $supplier->is_active) {
                throw ValidationException::withMessages(['supplier_id' => __('purchases.errors.supplier_inactive')]);
            }
            $account = Account::find($accountId);
            if (! $account || ! $account->is_active) {
                throw ValidationException::withMessages(['account_id' => __('purchases.errors.account_inactive')]);
            }
            TransactionReference::assertUnused($reference, $account, SupplierPayment::class);
            if ($purchaseId !== null) {
                $p = Purchase::find($purchaseId);
                if (! $p || $p->supplier_id !== $supplier->id || $p->status !== 'active') {
                    throw ValidationException::withMessages(['purchase_id' => __('purchases.errors.purchase_mismatch')]);
                }
            }

            return $this->store($supplier->id, bcadd($amount, '0', 2), $account->id, $date, $purchaseId, $note, $by, $reference);
        });
    }

    /** Insert only (inputs already validated, caller holds the transaction). Used by PurchaseService for the immediate payment. */
    public function store(int $supplierId, string $amount, int $accountId, string $date, ?int $purchaseId, ?string $note, User $by, ?string $reference = null): SupplierPayment
    {
        return SupplierPayment::create([
            'payment_no' => PurchaseNumbers::next('supplier_payment', 'SPAY'),
            'supplier_id' => $supplierId, 'purchase_id' => $purchaseId, 'amount' => $amount, 'account_id' => $accountId,
            'paid_on' => $date, 'status' => 'active', 'reference' => $reference, 'note' => $note, 'created_by' => $by->id,
        ]);
    }

    public function reverse(SupplierPayment $p, string $reason, User $by): SupplierPayment
    {
        Gate::forUser($by)->authorize('supplier_payment.reverse');
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('purchases.errors.reason_required')]);
        }
        if (mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['reason' => __('validation.max.string', ['attribute' => __('validation.attributes.reason'), 'max' => Numeric::format(255)])]);
        }

        if (Cheque::where('supplier_payment_id', $p->id)->where('status', 'cleared')->exists()) {
            throw new PurchaseRuleException('cheques.errors.use_register');
        }

        return DB::transaction(fn () => $this->reverseNow($p, $reason, $by));
    }

    /** No permission check: the purchase void reverses its own immediate payment. Caller holds the transaction. */
    public function reverseNow(SupplierPayment $p, string $reason, User $by): SupplierPayment
    {
        $fresh = SupplierPayment::lockForUpdate()->findOrFail($p->id);
        if ($fresh->status === 'reversed') {
            throw new PurchaseRuleException('purchases.errors.already_reversed');
        }
        $fresh->update(['status' => 'reversed', 'reverse_reason' => $reason, 'reversed_by' => $by->id, 'reversed_at' => now()]);
        $this->audit->record(AuditAction::PAYMENT_REVERSED, $fresh, ['status' => 'active'], ['status' => 'reversed'], $reason);
        $p->setRawAttributes($fresh->getAttributes(), true);

        return $p;
    }

    /** filters: supplier_id, account_id, from, to, status. */
    public function search(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return SupplierPayment::with(['supplier:id,code,name', 'account:id,name', 'purchase:id,purchase_no'])
            ->when(! empty($filters['supplier_id']), fn ($q) => $q->where('supplier_id', $filters['supplier_id']))
            ->when(! empty($filters['account_id']), fn ($q) => $q->where('account_id', $filters['account_id']))
            ->when(! empty($filters['from']), fn ($q) => $q->whereDate('paid_on', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($q) => $q->whereDate('paid_on', '<=', $filters['to']))
            ->when(in_array($filters['status'] ?? '', ['active', 'reversed'], true), fn ($q) => $q->where('status', $filters['status']))
            ->orderByDesc('paid_on')->orderByDesc('id')->paginate($perPage);
    }

    /** Lang key when the amount is more than the supplier is owed (allowed, becomes an advance). */
    public function overpaymentWarning(int $supplierId, string $amount): ?string
    {
        if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/', trim($amount))) {
            return null;
        }
        $due = $this->balance->for([$supplierId])[$supplierId]['due'] ?? '0.00';

        return bccomp(trim($amount), $due, 2) > 0 ? 'purchases.warnings.overpayment' : null;
    }
}
