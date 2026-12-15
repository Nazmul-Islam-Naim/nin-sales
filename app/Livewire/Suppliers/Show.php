<?php

namespace App\Livewire\Suppliers;

// contract: 008-supplier-master v1

use App\Domain\Suppliers\SupplierBalance;
use App\Domain\Suppliers\SupplierRuleException;
use App\Domain\Suppliers\SupplierService;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public int $supplierId = 0;

    public string $from = '';

    public string $to = '';

    public bool $showVoid = false;

    /** '' | deactivate | delete */
    public string $dialog = '';

    public string $dialogError = '';

    public function mount(mixed $supplier = null): void
    {
        $this->authorize('supplier.view');
        $this->supplierId = (int) (is_object($supplier) ? $supplier->getKey() : $supplier);
        app(SupplierService::class)->find($this->supplierId); // 404 for an unknown id
        $this->from = Carbon::today()->subDays(90)->toDateString();
        $this->to = Carbon::today()->toDateString();
    }

    public function open(string $dialog): void
    {
        $this->authorize('supplier.update');
        abort_unless(in_array($dialog, ['deactivate', 'delete'], true), 422);
        $this->dialog = $dialog;
        $this->dialogError = '';
    }

    public function closeDialog(): void
    {
        $this->dialog = '';
        $this->dialogError = '';
    }

    public function setActive(bool $active, SupplierService $svc): void
    {
        $this->authorize('supplier.update');
        $user = auth()->user();
        try {
            $svc->setActive($svc->find($this->supplierId), $active, $user);
        } catch (SupplierRuleException $e) {
            $this->dialogError = __($e->getMessage());

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __($active ? 'suppliers.reactivated' : 'suppliers.deactivated'));
    }

    public function delete(SupplierService $svc): mixed
    {
        $this->authorize('supplier.update');
        try {
            $svc->delete($svc->find($this->supplierId), auth()->user());
        } catch (SupplierRuleException $e) {
            $this->dialogError = __($e->getMessage()); // has activity: shown inline, deactivate is offered

            return null;
        }

        return $this->redirect('/suppliers');
    }

    private function parse(string $d, Carbon $fallback): Carbon
    {
        try {
            return $d !== '' ? Carbon::parse($d) : $fallback;
        } catch (\Throwable) {
            return $fallback;
        }
    }

    public function render(SupplierService $svc, SupplierBalance $balance): View
    {
        $this->authorize('supplier.view');
        $s = $svc->find($this->supplierId);
        $from = $this->parse($this->from, Carbon::today()->subDays(90))->startOfDay();
        $to = $this->parse($this->to, Carbon::today())->endOfDay();
        $rangeBad = $from->gt($to);
        $b = $balance->for([$s->id])[$s->id] ?? null;

        return view('livewire.suppliers.show', [
            's' => $s,
            'b' => $b,
            'ledger' => $rangeBad ? ['opening' => '0.00', 'rows' => [], 'closing' => '0.00'] : $balance->ledger($s, $from, $to, $this->showVoid),
            'rangeBad' => $rangeBad,
            'canUpdate' => auth()->user()->can('supplier.update'),
        ])->extends('layouts.app')->layoutData(['title' => __('suppliers.detail_title')]);
    }
}
