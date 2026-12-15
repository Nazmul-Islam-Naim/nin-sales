<?php

namespace App\Livewire\Retailers;

// contract: 007-retailer-master v1

use App\Domain\Retailers\RetailerBalance;
use App\Domain\Retailers\RetailerRuleException;
use App\Domain\Retailers\RetailerService;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public int $retailerId = 0;

    public string $from = '';

    public string $to = '';

    public bool $showVoid = false;

    /** '' | deactivate | delete */
    public string $dialog = '';

    public string $dialogError = '';

    public function mount(mixed $retailer = null): void
    {
        $this->authorize('retailer.view');
        $this->retailerId = (int) (is_object($retailer) ? $retailer->getKey() : $retailer);
        app(RetailerService::class)->find($this->retailerId); // 404 for an unknown id
        $this->from = Carbon::today()->subDays(90)->toDateString();
        $this->to = Carbon::today()->toDateString();
    }

    public function open(string $dialog): void
    {
        $this->authorize('retailer.update');
        abort_unless(in_array($dialog, ['deactivate', 'delete'], true), 422);
        $this->dialog = $dialog;
        $this->dialogError = '';
    }

    public function closeDialog(): void
    {
        $this->dialog = '';
        $this->dialogError = '';
    }

    public function setActive(bool $active, RetailerService $svc): void
    {
        $this->authorize('retailer.update');
        $user = auth()->user();
        try {
            $svc->setActive($svc->find($this->retailerId), $active, $user);
        } catch (RetailerRuleException $e) {
            $this->dialogError = __($e->getMessage());

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __($active ? 'retailers.reactivated' : 'retailers.deactivated'));
    }

    public function delete(RetailerService $svc): mixed
    {
        $this->authorize('retailer.update');
        try {
            $svc->delete($svc->find($this->retailerId), auth()->user());
        } catch (RetailerRuleException $e) {
            $this->dialogError = __($e->getMessage()); // has activity: shown inline, deactivate is offered

            return null;
        }

        return $this->redirect('/retailers');
    }

    private function parse(string $d, Carbon $fallback): Carbon
    {
        try {
            return $d !== '' ? Carbon::parse($d) : $fallback;
        } catch (\Throwable) {
            return $fallback;
        }
    }

    public function render(RetailerService $svc, RetailerBalance $balance): View
    {
        $this->authorize('retailer.view');
        $r = $svc->find($this->retailerId);
        $from = $this->parse($this->from, Carbon::today()->subDays(90))->startOfDay();
        $to = $this->parse($this->to, Carbon::today())->endOfDay();
        $rangeBad = $from->gt($to);
        $b = $balance->for([$r->id])[$r->id] ?? null;

        return view('livewire.retailers.show', [
            'r' => $r,
            'b' => $b,
            'ledger' => $rangeBad ? ['opening' => '0.00', 'rows' => [], 'closing' => '0.00'] : $balance->ledger($r, $from, $to, $this->showVoid),
            'rangeBad' => $rangeBad,
            'canUpdate' => auth()->user()->can('retailer.update'),
        ])->extends('layouts.app')->layoutData(['title' => __('retailers.detail_title')]);
    }
}
