<?php

namespace App\Domain\Deliveries;

use App\Domain\Expenses\ExpenseData;
use App\Domain\Expenses\ExpenseLink;
use App\Domain\Expenses\ExpenseService;
use App\Models\Delivery;
use App\Models\DeliveryStatusLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use App\Support\Numeric;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** One delivery per invoice. Status only moves through DeliveryStateMachine, and every move is logged. */
class DeliveryService
{
    public const METHODS = ['own', 'courier', 'pickup'];

    public const STATUSES = ['pending', 'packed', 'on_the_way', 'delivered', 'cancelled'];

    public function __construct(private AuditService $audit, private DeliveryAccess $access, private ExpenseService $expenses) {}

    public function create(int $invoiceId, DeliveryData $d, User $by): Delivery
    {
        Gate::forUser($by)->authorize('delivery.update');
        $this->access->assertOffice($by);
        $values = $this->validated($d);

        return DB::transaction(function () use ($invoiceId, $values, $by) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoiceId); // serialises with a second create and with the invoice void
            if ($invoice->status === 'void') {
                throw new DeliveryRuleException('deliveries.errors.invoice_void');
            }
            if (Delivery::where('invoice_id', $invoice->id)->exists()) {
                throw new DeliveryRuleException('deliveries.errors.already_exists');
            }
            $delivery = Delivery::create($values + ['invoice_id' => $invoice->id, 'status' => 'pending']);
            $this->log($delivery, null, 'pending', $by);

            return $delivery;
        });
    }

    /** Courier details and note while the delivery is open; the method itself only before packing and off a trip. */
    public function updateDetails(Delivery $delivery, DeliveryData $d, User $by): Delivery
    {
        Gate::forUser($by)->authorize('delivery.update');
        $this->access->assertOffice($by);
        $values = $this->validated($d);

        return DB::transaction(function () use ($delivery, $values) {
            $fresh = Delivery::lockForUpdate()->findOrFail($delivery->id);
            if ($fresh->status === 'cancelled') {
                throw new DeliveryRuleException('deliveries.errors.is_cancelled');
            }
            if ($values['method'] !== $fresh->method && ($fresh->status !== 'pending' || $fresh->trip_id)) {
                throw new DeliveryRuleException('deliveries.errors.method_locked');
            }
            if (bccomp($values['courier_fee'], (string) $fresh->courier_fee, 2) !== 0 && $this->hasExpense($fresh)) {
                throw new DeliveryRuleException('deliveries.errors.fee_booked');
            }
            $fresh->update($values);

            return $fresh;
        });
    }

    /** One step forward or back, or cancel. Reopening a delivered one and cancelling are audited. */
    public function changeStatus(Delivery $delivery, string $to, User $by, ?string $reason = null): Delivery
    {
        return DB::transaction(function () use ($delivery, $to, $by, $reason) {
            $fresh = Delivery::lockForUpdate()->findOrFail($delivery->id);
            $this->access->assertSees($fresh, $by); // on the locked row: the delivery may have left the driver's trip
            $from = $fresh->status;
            $permission = DeliveryStateMachine::permissionFor($fresh->method, $from, $to);
            if ($permission === null) {
                throw new DeliveryRuleException('deliveries.errors.bad_move', ['from' => __('deliveries.status.'.$from), 'to' => in_array($to, self::STATUSES, true) ? __('deliveries.status.'.$to) : $to]);
            }
            Gate::forUser($by)->authorize($permission);
            $reason = trim((string) $reason);
            if ($to === 'cancelled') {
                if ($reason === '') {
                    throw ValidationException::withMessages(['reason' => __('deliveries.errors.reason_required')]);
                }
                if (mb_strlen($reason) > 255) {
                    throw ValidationException::withMessages(['reason' => __('deliveries.errors.too_long', ['max' => Numeric::format(255)])]);
                }
            }

            $this->apply($fresh, $to, $by, $to === 'cancelled' ? $reason : null);
            if ($to === 'cancelled') {
                $this->audit->record(AuditAction::DELIVERY_CANCELLED, $fresh, ['status' => $from], ['status' => $to], $reason);
            } elseif ($from === 'delivered') {
                $this->audit->record(AuditAction::DELIVERY_REOPENED, $fresh, ['status' => $from], ['status' => $to], $reason ?: null);
            }

            return $fresh;
        });
    }

    /** Writes the status and its log row. The caller holds the row lock and has checked the move (TripService uses it too). */
    public function apply(Delivery $locked, string $to, User $by, ?string $cancelReason = null): void
    {
        $from = $locked->status;
        $locked->update(['status' => $to, 'delivered_at' => $to === 'delivered' ? now() : null] + ($cancelReason === null ? [] : ['cancel_reason' => $cancelReason]));
        $this->log($locked, $from, $to, $by);
    }

    public function addExpenseForCourierFee(Delivery $delivery, int $accountId, User $by): Expense
    {
        Gate::forUser($by)->authorize('expense.create');
        $this->access->assertOffice($by);

        return DB::transaction(function () use ($delivery, $accountId, $by) {
            $fresh = Delivery::with('invoice:id,invoice_no')->lockForUpdate()->findOrFail($delivery->id);
            if ($fresh->method !== 'courier' || bccomp((string) $fresh->courier_fee, '0', 2) <= 0) {
                throw new DeliveryRuleException('deliveries.errors.no_fee');
            }
            if ($this->hasExpense($fresh)) {
                throw new DeliveryRuleException('deliveries.errors.fee_booked');
            }
            $category = ExpenseCategory::where('is_system', true)->orderBy('id')->firstOrFail();
            $note = trim($fresh->invoice->invoice_no.' '.$fresh->courier_name.' '.$fresh->tracking_no);

            return $this->expenses->create(
                new ExpenseData($category->id, $accountId, (string) $fresh->courier_fee, today()->toDateString(), $note),
                $by, null, new ExpenseLink(deliveryId: $fresh->id),
            )->expense;
        });
    }

    /** filters: q (invoice no or shop), status, method, trip_id, from, to (inclusive, creation date). */
    public function search(array $filters, User $by, int $perPage = 25): LengthAwarePaginator
    {
        Gate::forUser($by)->authorize('delivery.view');
        $q = trim((string) ($filters['q'] ?? ''));

        return $this->access->scopeDeliveries(Delivery::query(), $by)
            ->when($q !== '', fn ($w) => $w->whereHas('invoice', fn ($i) => $i->where('invoice_no', 'like', "%$q%")
                ->orWhereHas('retailer', fn ($r) => $r->withTrashed()->where('shop_name', 'like', "%$q%"))))
            ->when(in_array($filters['status'] ?? '', self::STATUSES, true), fn ($w) => $w->where('status', $filters['status']))
            ->when(in_array($filters['method'] ?? '', self::METHODS, true), fn ($w) => $w->where('method', $filters['method']))
            ->when(! empty($filters['trip_id']), fn ($w) => $w->where('trip_id', $filters['trip_id']))
            ->when(! empty($filters['from']), fn ($w) => $w->whereDate('created_at', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($w) => $w->whereDate('created_at', '<=', $filters['to']))
            ->orderByDesc('id')->paginate($perPage);
    }

    /** 404 for an unknown id, 403 for another driver's delivery. */
    public function find(int $id, User $by): Delivery
    {
        Gate::forUser($by)->authorize('delivery.view');
        $delivery = Delivery::with(['logs.user:id,name', 'trip'])->findOrFail($id);
        $this->access->assertSees($delivery, $by);

        return $delivery;
    }

    /** @return list<string> statuses this user may move the delivery to now (cancel included) */
    public function movesFor(Delivery $d, User $by): array
    {
        $gate = Gate::forUser($by);

        return array_values(array_filter(self::STATUSES, fn ($to) => ($p = DeliveryStateMachine::permissionFor($d->method, $d->status, $to)) !== null && $gate->allows($p)));
    }

    /** Voided expenses count too: expenses.delivery_id is unique. */
    public function hasExpense(Delivery $d): bool
    {
        return Expense::where('delivery_id', $d->id)->exists();
    }

    private function log(Delivery $d, ?string $from, string $to, User $by): void
    {
        DeliveryStatusLog::create(['delivery_id' => $d->id, 'from_status' => $from, 'to_status' => $to, 'changed_by' => $by->id, 'changed_at' => now()]);
    }

    /** @return array{method:string, courier_name:?string, tracking_no:?string, courier_fee:string, note:?string} */
    private function validated(DeliveryData $d): array
    {
        $text = fn (?string $v) => ($v = trim((string) $v)) === '' ? null : $v;
        $courier = $d->method === 'courier';
        $values = [
            'method' => $d->method, 'courier_name' => $courier ? $text($d->courierName) : null, 'tracking_no' => $courier ? $text($d->trackingNo) : null,
            'courier_fee' => $courier ? ($text($d->courierFee) ?? '0') : '0', 'note' => $text($d->note),
        ];
        $err = [];
        if (! in_array($d->method, self::METHODS, true)) {
            $err['method'] = __('deliveries.errors.method_invalid');
        }
        if ($courier && $values['courier_name'] === null) {
            $err['courierName'] = __('deliveries.errors.courier_required');
        }
        foreach (['courier_name' => ['courierName', 100], 'tracking_no' => ['trackingNo', 60], 'note' => ['note', 255]] as $column => [$field, $max]) {
            if (mb_strlen((string) $values[$column]) > $max) {
                $err[$field] = __('deliveries.errors.too_long', ['max' => Numeric::format($max)]);
            }
        }
        if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/', $values['courier_fee'])) {
            $err['courierFee'] = __('deliveries.errors.fee_invalid');
        }
        if ($err) {
            throw ValidationException::withMessages($err);
        }

        return ['courier_fee' => bcadd($values['courier_fee'], '0', 2)] + $values;
    }
}
