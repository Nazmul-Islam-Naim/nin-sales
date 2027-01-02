<?php

namespace App\Livewire\Cheques;

// spec: 033-mobile-banking-and-cheques

use App\Domain\Accounts\AccountService;
use App\Domain\Cheques\ChequeRuleException;
use App\Domain\Cheques\ChequeService;
use App\Models\Cheque;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $direction = '';

    #[Url(except: 'pending')]
    public string $state = 'pending';

    #[Url(except: '')]
    public string $q = '';

    /** '' | clear | bounce | cancel */
    #[Locked]
    public string $dialog = '';

    #[Locked]
    public int $chequeId = 0;

    public string $accountId = '';

    public string $date = '';

    public string $reason = '';

    public function mount(): void
    {
        $may = ChequeService::visible(auth()->user());
        abort_if($may === [], 403);
        if (! in_array($this->direction, $may, true)) {
            $this->direction = $may[0];
        }
    }

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    public function show(string $direction, string $state): void
    {
        $this->direction = in_array($direction, Cheque::DIRECTIONS, true) ? $direction : $this->direction;
        $this->state = $state;
        $this->resetPage();
    }

    public function open(string $dialog, int $id, AccountService $accounts): void
    {
        $c = Cheque::findOrFail($id);
        $this->authorize(ChequeService::ability($c->direction, 'create'));
        $this->resetErrorBag();
        $this->dialog = in_array($dialog, ['clear', 'bounce', 'cancel'], true) ? $dialog : '';
        $this->chequeId = $c->id;
        $this->reason = '';
        $this->date = today()->toDateString();
        $this->accountId = (string) ($c->account_id ?? $accounts->picker('bank')->first()?->id ?? '');
    }

    public function closeDialog(): void
    {
        $this->dialog = '';
        $this->chequeId = 0;
        $this->resetErrorBag();
    }

    public function confirm(ChequeService $svc): void
    {
        $u = auth()->user();
        match ($this->dialog) {
            'clear' => $this->run(fn () => $svc->clear($this->chequeId, (int) $this->accountId, $this->date, $u), 'cleared'),
            'bounce' => $this->run(fn () => $svc->bounce($this->chequeId, $this->reason, $u), 'bounced'),
            'cancel' => $this->run(fn () => $svc->cancel($this->chequeId, $this->reason, $u), 'cancelled'),
            default => null,
        };
    }

    public function depositAgain(int $id, ChequeService $svc): void
    {
        $this->run(fn () => $svc->depositAgain($id, auth()->user()), 'redeposited');
    }

    private function run(callable $work, string $toast): void
    {
        $this->resetErrorBag();
        try {
            $work();
        } catch (ChequeRuleException $e) {
            $this->closeDialog();
            $this->addError('form', __($e->getMessage()));

            return;
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $msgs) {
                $this->addError(['account_id' => 'accountId'][$key] ?? $key, $msgs[0]);
            }

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __('cheques.toast.'.$toast));
    }

    public function render(ChequeService $svc, AccountService $accounts): View
    {
        $u = auth()->user();
        $state = in_array($this->state, Cheque::STATES, true) ? $this->state : '';

        return view('livewire.cheques.index', [
            'rows' => $svc->search(['direction' => $this->direction, 'state' => $state, 'q' => $this->q], $u),
            'current' => $state,
            'totals' => $svc->pendingTotals($this->direction, $u),
            'directions' => ChequeService::visible($u),
            'canCreate' => $u->can(ChequeService::ability($this->direction, 'create')),
            'canReverse' => $u->can(ChequeService::ability($this->direction, 'reverse')),
            'cheque' => $this->dialog !== '' ? Cheque::find($this->chequeId) : null,
            'banks' => $this->dialog === 'clear' ? $accounts->picker('bank') : collect(),
        ])->extends('layouts.app')->layoutData(['title' => __('cheques.title')]);
    }
}
