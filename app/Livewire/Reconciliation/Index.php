<?php

namespace App\Livewire\Reconciliation;

// spec: 034-bank-reconciliation

use App\Domain\Reconciliation\ReconciliationException;
use App\Domain\Reconciliation\ReconciliationService;
use App\Domain\Reconciliation\StatementService;
use App\Models\BankStatementLine;
use App\Support\Numeric;
use Carbon\Carbon;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class Index extends Component
{
    /** Rows drawn per list; the counts always cover all. */
    private const SHOWN = 100;

    #[Url(as: 'account', except: '')]
    public string $accountId = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Locked]
    public int $lineId = 0;

    /** @var list<string> */
    public array $picked = [];

    public function mount(): void
    {
        $this->authorize('account.reconcile');
        $accounts = StatementService::accounts();
        if (! $accounts->contains('id', (int) $this->accountId)) {
            $latest = BankStatementLine::whereIn('account_id', $accounts->pluck('id'))->latest('id')->value('account_id');
            $this->accountId = (string) ($latest ?? $accounts->first()?->id ?? '');
        }
        if (! $this->day($this->from) || ! $this->day($this->to)) {
            $this->latestMonth();
        }
    }

    public function updatedAccountId(): void
    {
        $this->resetErrorBag();
        $this->latestMonth();
    }

    private function latestMonth(): void
    {
        $last = BankStatementLine::where('account_id', (int) $this->accountId)->max('line_date');
        $day = $last ? Carbon::parse($last) : today();
        [$this->from, $this->to] = [$day->copy()->startOfMonth()->toDateString(), $day->copy()->endOfMonth()->toDateString()];
    }

    private function day(string $d): ?Carbon
    {
        return Carbon::hasFormat($d, 'Y-m-d') ? Carbon::createFromFormat('Y-m-d', $d)->startOfDay() : null;
    }

    public function confirm(int $lineId, string $key, ReconciliationService $svc): void
    {
        $this->run(fn () => $svc->match($lineId, [$key], auth()->user()), __('reconciliation.toast.matched'));
    }

    /** @param list<array{0: int, 1: string}> $pairs exactly the pairs that were on the screen */
    public function confirmAll(array $pairs, ReconciliationService $svc): void
    {
        $this->resetErrorBag();
        $done = 0;
        foreach (array_slice($pairs, 0, self::SHOWN) as $p) {
            try {
                $svc->match((int) ($p[0] ?? 0), [(string) ($p[1] ?? '')], auth()->user());
                $done++;
            } catch (ReconciliationException) {
                // changed meanwhile: it stays in the list with its new state
            }
        }
        $this->dispatch('toast', type: $done ? 'ok' : 'bad', message: __('reconciliation.toast.matched_many', ['n' => Numeric::format($done)]));
    }

    public function unmatch(int $lineId, ReconciliationService $svc): void
    {
        $this->run(fn () => $svc->unmatch($lineId, auth()->user()), __('reconciliation.toast.unmatched'));
    }

    public function pick(int $lineId): void
    {
        $this->authorize('account.reconcile');
        $this->resetErrorBag();
        $this->lineId = $lineId;
        $this->picked = [];
    }

    public function closeDialog(): void
    {
        $this->lineId = 0;
        $this->picked = [];
        $this->resetErrorBag();
    }

    public function matchPicked(ReconciliationService $svc): void
    {
        if ($this->picked === []) {
            $this->addError('picked', __('reconciliation.errors.pick'));

            return;
        }
        $this->resetErrorBag();
        try {
            $svc->match($this->lineId, array_map(strval(...), $this->picked), auth()->user());
        } catch (ReconciliationException $e) {
            $this->addError('picked', __($e->getMessage(), $e->params));

            return;
        }
        $this->closeDialog();
        $this->dispatch('toast', type: 'ok', message: __('reconciliation.toast.matched'));
    }

    private function run(callable $work, string $toast): void
    {
        $this->resetErrorBag();
        try {
            $work();
        } catch (ReconciliationException $e) {
            $this->addError('form', __($e->getMessage(), $e->params));

            return;
        }
        $this->dispatch('toast', type: 'ok', message: $toast);
    }

    public function render(ReconciliationService $svc): View
    {
        $this->authorize('account.reconcile');
        [$from, $to] = [$this->day($this->from), $this->day($this->to)];
        $bad = ! $from || ! $to || $from->gt($to) || $from->diffInDays($to) > 366;
        $accounts = StatementService::accounts();
        $ready = ! $bad && $accounts->contains('id', (int) $this->accountId);
        $line = $this->lineId ? BankStatementLine::where('account_id', (int) $this->accountId)->find($this->lineId) : null;

        return view('livewire.reconciliation.index', [
            'accounts' => $accounts, 'rangeBad' => $bad, 'shown' => self::SHOWN,
            'o' => $ready ? $svc->overview((int) $this->accountId, $from, $to, auth()->user()) : null,
            'hasLines' => BankStatementLine::where('account_id', (int) $this->accountId)->exists(),
            'line' => $line,
            'candidates' => $line ? $svc->candidates($line->id, auth()->user()) : [],
        ])->extends('layouts.app')->layoutData(['title' => __('reconciliation.title')]);
    }
}
