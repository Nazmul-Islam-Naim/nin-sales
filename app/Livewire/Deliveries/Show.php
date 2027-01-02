<?php

namespace App\Livewire\Deliveries;

// spec: 019-delivery-and-trips

use App\Domain\Accounts\AccountService;
use App\Domain\Deliveries\DeliveryAccess;
use App\Domain\Deliveries\DeliveryData;
use App\Domain\Deliveries\DeliveryService;
use App\Domain\Deliveries\DeliveryViewModel;
use App\Models\Expense;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Money (invoice total, courier fee) is only loaded for office users; a driver's page state holds the id alone. */
class Show extends Component
{
    use UiHelpers;

    #[Locked]
    public int $deliveryId = 0;

    /** '' | cancel | edit | expense */
    public string $dialog = '';

    public string $reason = '';

    public string $method = 'own';

    public string $courierName = '';

    public string $trackingNo = '';

    public string $courierFee = '';

    public string $note = '';

    public string $accountId = '';

    public function mount(string $delivery, DeliveryService $svc): void
    {
        $this->deliveryId = $svc->find((int) $delivery, auth()->user())->id;
    }

    public function move(string $to, DeliveryService $svc): void
    {
        if ($to === 'cancelled') { // only through the dialog, which asks for the reason
            return;
        }
        $user = auth()->user();
        if ($this->attempt(fn () => $svc->changeStatus($svc->find($this->deliveryId, $user), $to, $user))) {
            $this->dispatch('toast', type: 'ok', message: __('deliveries.toast.moved', ['status' => __('deliveries.status.'.$to)]));
        }
    }

    public function open(string $dialog, DeliveryService $svc, DeliveryAccess $access, AccountService $accounts): void
    {
        $user = auth()->user();
        $delivery = $svc->find($this->deliveryId, $user);
        $this->closeDialog();
        if ($dialog === 'cancel') {
            $this->authorize('delivery.cancel');
        } else {
            $this->authorize($dialog === 'expense' ? 'expense.create' : 'delivery.update');
            $access->assertOffice($user);
            $this->fill(['method' => $delivery->method, 'courierName' => (string) $delivery->courier_name, 'trackingNo' => (string) $delivery->tracking_no, 'courierFee' => (string) $delivery->courier_fee, 'note' => (string) $delivery->note]);
            $this->accountId = $dialog === 'expense' ? (string) ($accounts->picker()->first()->id ?? '') : '';
        }
        $this->dialog = in_array($dialog, ['cancel', 'edit', 'expense'], true) ? $dialog : '';
    }

    public function closeDialog(): void
    {
        $this->reset('dialog', 'reason', 'method', 'courierName', 'trackingNo', 'courierFee', 'note', 'accountId');
        $this->resetErrorBag();
    }

    public function confirmCancel(DeliveryService $svc): void
    {
        $user = auth()->user();
        $this->finish(fn () => $svc->changeStatus($svc->find($this->deliveryId, $user), 'cancelled', $user, $this->reason), 'cancelled');
    }

    public function saveDetails(DeliveryService $svc): void
    {
        $user = auth()->user();
        $data = new DeliveryData($this->method, $this->courierName, $this->trackingNo, $this->num($this->courierFee), $this->note);
        $this->finish(fn () => $svc->updateDetails($svc->find($this->deliveryId, $user), $data, $user), 'saved');
    }

    public function addExpense(DeliveryService $svc): void
    {
        $user = auth()->user();
        $this->finish(fn () => $svc->addExpenseForCourierFee($svc->find($this->deliveryId, $user), (int) $this->accountId, $user), 'expense_added');
    }

    private function finish(\Closure $work, string $toast): void
    {
        if ($this->attempt($work)) {
            $this->closeDialog();
            $this->dispatch('toast', type: 'ok', message: __('deliveries.toast.'.$toast));
        }
    }

    public function render(DeliveryService $svc, DeliveryAccess $access, AccountService $accounts): View
    {
        $user = auth()->user();
        $delivery = $svc->find($this->deliveryId, $user);
        $office = ! $access->restricted($user);
        $moves = $svc->movesFor($delivery, $user);
        $isCourier = $delivery->method === 'courier';

        return view('livewire.deliveries.show', [
            'd' => DeliveryViewModel::collect(collect([$delivery]))[0],
            'logs' => $delivery->logs,
            'cancelReason' => $delivery->cancel_reason,
            'moves' => array_values(array_diff($moves, ['cancelled'])),
            'canCancel' => in_array('cancelled', $moves, true),
            'canEdit' => $office && $user->can('delivery.update') && $delivery->status !== 'cancelled',
            'canTrip' => $user->can('trip.view'),
            // office only: never built for a driver
            'money' => $office ? [
                'invoice_total' => (string) $delivery->invoice()->value('total'),
                'courier' => $isCourier ? ['name' => $delivery->courier_name, 'tracking' => $delivery->tracking_no, 'fee' => (string) $delivery->courier_fee] : null,
                'expense_no' => $isCourier ? Expense::where('delivery_id', $delivery->id)->value('expense_no') : null,
            ] : null,
            'canExpense' => $office && $isCourier && $user->can('expense.create') && bccomp((string) $delivery->courier_fee, '0', 2) > 0 && ! $svc->hasExpense($delivery),
            'accounts' => $this->dialog === 'expense' ? $accounts->picker() : collect(),
            'saved' => (bool) session('delivery_saved'),
        ])->extends('layouts.app')->layoutData(['title' => __('deliveries.title.show')]);
    }
}
