<?php

namespace App\Domain\CashBook;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Accounts\AccountBalanceSourceRegistry;
use App\Domain\Accounts\CashEntry;
use App\Models\Account;
use App\Models\CashCount;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;

/** Stores nothing. Totals come from AccountBalance and rows from the same sources, so the book cannot disagree with the balances. */
class CashBookService
{
    public function __construct(private AccountBalance $balance, private AccountBalanceSourceRegistry $sources) {}

    /** $from and $to are whole days, both included. */
    public function forAccount(int $accountId, Carbon $from, Carbon $to, User $by, bool $includeVoid = false): CashBookResult
    {
        Gate::forUser($by)->authorize('account.view');
        $account = Account::withTrashed()->findOrFail($accountId);
        $before = $this->balance->for([$accountId], $from->copy()->subDay())[$accountId];
        $until = $this->balance->for([$accountId], $to)[$accountId];

        $entries = [];
        foreach ($this->sources->all() as $source) {
            foreach ($source->entries([$accountId], $from, $to) as $entry) {
                if ($includeVoid || ! $entry->isVoid) {
                    $entries[] = $entry;
                }
            }
        }
        // string keys: comparing Carbon objects is what made a 5,000 row month slow
        $keys = array_map(fn (CashEntry $e) => $e->date->format('Ymd').$e->createdAt->format('YmdHisu'), $entries);
        asort($keys, SORT_STRING); // stable: equal keys keep the source order

        $running = $before['balance'];
        $rows = [];
        foreach (array_keys($keys) as $i) {
            $entry = $entries[$i];
            if (! $entry->isVoid) {
                $running = bcsub(bcadd($running, $entry->in, 2), $entry->out, 2);
            }
            $rows[] = ['entry' => $entry, 'running' => $entry->isVoid ? null : $running];
        }

        return new CashBookResult(
            $account, $from, $to, $before['balance'], bcsub($until['in'], $before['in'], 2), bcsub($until['out'], $before['out'], 2), $until['balance'], $rows,
            CashCount::with('user:id,name')->where('account_id', $accountId)->whereDate('count_date', $to->toDateString())->first(),
        );
    }
}
