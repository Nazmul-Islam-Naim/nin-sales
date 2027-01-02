<?php

namespace App\Domain\Reconciliation;

// spec: 034-bank-reconciliation

use App\Domain\Accounts\AccountBalance;
use App\Domain\Accounts\AccountBalanceSourceRegistry;
use App\Domain\Accounts\CashEntry;
use App\Models\BankMatch;
use App\Models\BankStatementLine;
use App\Models\Payment;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Compares bank lines with account entries. It only ever writes bank_matches: no entry, due or balance changes here. */
class ReconciliationService
{
    /** A suggested pair is at most this many days apart. */
    public const NEAR = 3;

    /** A pair made by hand may be further apart (a cheque that cleared late). */
    public const FAR = 45;

    public function __construct(private AccountBalanceSourceRegistry $sources, private AccountBalance $balance, private AuditService $audit) {}

    /**
     * Everything the page shows for one account and period.
     *
     * @return array{book: string, bank: ?string, bank_date: ?Carbon, suggestions: list<array{line: BankStatementLine, entry: CashEntry, key: string, days: int, sure: bool}>, lines: Collection, entries: array<string, CashEntry>, matched: Collection, all: array<string, CashEntry>}
     *                                                                                                                                                                                                                                                                                   lines and entries = still unmatched and not suggested
     */
    public function overview(int $accountId, Carbon $from, Carbon $to, User $by): array
    {
        $this->authorize($accountId, $by);
        $all = $this->entries($accountId, $from->copy()->subDays(self::FAR), $to->copy()->addDays(self::FAR));
        $lines = BankStatementLine::with(['matches.user:id,name'])->where('account_id', $accountId)
            ->whereDate('line_date', '>=', $from)->whereDate('line_date', '<=', $to)->orderBy('line_date')->orderBy('bank_statement_id')->orderBy('position')->get();
        [$matched, $open] = $lines->partition(fn (BankStatementLine $l) => $this->holds($l, $all));
        $broken = $open->filter(fn (BankStatementLine $l) => $l->matches->isNotEmpty());
        $free = array_diff_key(array_filter($all, fn (CashEntry $e) => ! $e->isVoid), $this->taken($accountId));

        $suggestions = $this->suggest($open->diff($broken), $free);
        $lineIds = array_map(fn (array $s) => $s['line']->id, $suggestions);
        $keys = array_flip(array_column($suggestions, 'key'));
        $last = BankStatementLine::where('account_id', $accountId)->whereNotNull('balance')->whereDate('line_date', '<=', $to)->orderByDesc('line_date')->orderByDesc('bank_statement_id')->orderByDesc('position')->first();

        return [
            'book' => $this->balance->for([$accountId], $last ? $last->line_date->copy() : $to)[$accountId]['balance'],
            'bank' => $last?->balance, 'bank_date' => $last?->line_date,
            'suggestions' => $suggestions,
            'lines' => $open->reject(fn (BankStatementLine $l) => in_array($l->id, $lineIds, true))->values(),
            'entries' => array_filter($free, fn (CashEntry $e, string $k) => ! isset($keys[$k]) && $e->date->betweenIncluded($from->copy()->startOfDay(), $to->copy()->endOfDay()), ARRAY_FILTER_USE_BOTH),
            'matched' => $matched->values(), 'all' => $all,
        ];
    }

    /** Entries a line could be matched with by hand, nearest date first. @return array<string, CashEntry> */
    public function candidates(int $lineId, User $by): array
    {
        $line = BankStatementLine::findOrFail($lineId);
        $this->authorize($line->account_id, $by);
        $free = array_diff_key($this->around($line), $this->taken($line->account_id));
        $free = array_filter($free, fn (CashEntry $e) => ! $e->isVoid && self::isIn($e) === $line->isIn() && bccomp(self::amount($e), $line->amount(), 2) <= 0);
        uasort($free, fn (CashEntry $a, CashEntry $b) => self::days($a, $line) <=> self::days($b, $line));

        return $free;
    }

    /** @param list<string> $keys "type:id" of the entries; together they must equal the line */
    public function match(int $lineId, array $keys, User $by): void
    {
        $keys = array_values(array_unique($keys));
        try {
            DB::transaction(function () use ($lineId, $keys, $by): void {
                $line = BankStatementLine::lockForUpdate()->findOrFail($lineId);
                $this->authorize($line->account_id, $by);
                // Plain read: the line above is locked, and locking an empty range here would deadlock with other lines.
                if (BankMatch::where('bank_statement_line_id', $line->id)->exists()) {
                    throw new ReconciliationException('reconciliation.errors.already');
                }
                $around = $this->around($line);
                $sum = '0.00';
                $rows = [];
                foreach ($keys as $key) {
                    $e = $around[$key] ?? null;
                    if (! $e || $e->isVoid || self::isIn($e) !== $line->isIn()) {
                        throw new ReconciliationException('reconciliation.errors.entry_gone');
                    }
                    $sum = bcadd($sum, self::amount($e), 2);
                    $rows[] = ['bank_statement_line_id' => $line->id, 'account_id' => $line->account_id, 'source_type' => $e->sourceType, 'source_id' => $e->sourceId, 'amount' => self::amount($e), 'matched_by' => $by->id];
                }
                if (bccomp($sum, $line->amount(), 2) !== 0) {
                    throw new ReconciliationException('reconciliation.errors.sum');
                }
                foreach ($rows as $row) {
                    BankMatch::create($row);
                }
            }, 5);
        } catch (UniqueConstraintViolationException) {
            throw new ReconciliationException('reconciliation.errors.already');
        }
    }

    public function unmatch(int $lineId, User $by): void
    {
        DB::transaction(function () use ($lineId, $by): void {
            $line = BankStatementLine::lockForUpdate()->findOrFail($lineId);
            $this->authorize($line->account_id, $by);
            $keys = $line->matches()->get()->map->key()->all();
            if ($keys === []) {
                return;
            }
            $line->matches()->delete();
            $this->audit->record(AuditAction::STATEMENT_UNMATCHED, $line, ['entries' => $keys], ['date' => $line->line_date->toDateString(), 'amount' => $line->amount()]);
        }, 5);
    }

    public static function amount(CashEntry $e): string
    {
        return self::isIn($e) ? $e->in : $e->out;
    }

    public static function isIn(CashEntry $e): bool
    {
        return bccomp($e->in, '0', 2) > 0;
    }

    private static function days(CashEntry $e, BankStatementLine $l): int
    {
        return (int) abs($e->date->copy()->startOfDay()->diffInDays($l->line_date->copy()->startOfDay()));
    }

    private function authorize(int $accountId, User $by): void
    {
        Gate::forUser($by)->authorize('account.reconcile');
        if (! StatementService::accounts()->contains('id', $accountId)) {
            throw new ReconciliationException('reconciliation.errors.account');
        }
    }

    /** @return array<string, CashEntry> "type:id" => entry, void ones too */
    private function entries(int $accountId, Carbon $from, Carbon $to): array
    {
        $out = [];
        foreach ($this->sources->all() as $source) {
            foreach ($source->entries([$accountId], $from, $to) as $e) {
                $out[$e->sourceType.':'.$e->sourceId] = $e;
            }
        }

        return $out;
    }

    /** @return array<string, CashEntry> */
    private function around(BankStatementLine $line): array
    {
        return $this->entries($line->account_id, $line->line_date->copy()->subDays(self::FAR), $line->line_date->copy()->addDays(self::FAR));
    }

    /** @return array<string, int> keys of entries that already belong to a bank line */
    private function taken(int $accountId): array
    {
        return BankMatch::where('account_id', $accountId)->get(['source_type', 'source_id'])->mapWithKeys(fn (BankMatch $m) => [$m->key() => 1])->all();
    }

    /** False when an entry was voided or changed after the match. @param array<string, CashEntry> $all */
    private function holds(BankStatementLine $line, array $all): bool
    {
        return $line->matches->isNotEmpty() && $line->matches->every(function (BankMatch $m) use ($all): bool {
            $e = $all[$m->key()] ?? null;

            return $e !== null && ! $e->isVoid && bccomp(self::amount($e), $m->amount, 2) === 0;
        });
    }

    /**
     * @param  Collection<int, BankStatementLine>  $lines
     * @param  array<string, CashEntry>  $free
     * @return list<array{line: BankStatementLine, entry: CashEntry, key: string, days: int, sure: bool}>
     */
    private function suggest(Collection $lines, array $free): array
    {
        $refs = $this->references($free);
        $byAmount = [];
        foreach ($free as $key => $e) {
            $byAmount[(self::isIn($e) ? 'in' : 'out').self::amount($e)][] = $key;
        }
        $pairs = [];
        foreach ($lines as $line) {
            $text = mb_strtoupper((string) preg_replace('/\s+/u', '', $line->description.'|'.$line->reference));
            foreach ($byAmount[($line->isIn() ? 'in' : 'out').$line->amount()] ?? [] as $key) {
                $days = self::days($free[$key], $line);
                if ($days <= self::NEAR) {
                    $ref = $refs[$key] ?? '';
                    $named = mb_strlen($ref) >= 4 && str_contains($text, $ref);
                    $pairs[] = ['line' => $line, 'entry' => $free[$key], 'key' => $key, 'days' => $days, 'rank' => $named ? -1 : $days];
                }
            }
        }
        usort($pairs, fn (array $a, array $b) => $a['rank'] <=> $b['rank']); // stable: equal ranks keep the date order
        $out = $usedLines = $usedKeys = [];
        $lineRanks = $keyRanks = [];
        foreach ($pairs as $p) {
            $lineRanks[$p['line']->id][] = $p['rank'];
            $keyRanks[$p['key']][] = $p['rank'];
        }
        foreach ($pairs as $p) {
            if (isset($usedLines[$p['line']->id]) || isset($usedKeys[$p['key']])) {
                continue;
            }
            $usedLines[$p['line']->id] = $usedKeys[$p['key']] = true;
            // sure = nothing else fits this line or this entry as well
            $fits = fn (array $ranks): int => count(array_filter($ranks, fn (int $r) => $r <= $p['rank']));
            $sure = $fits($lineRanks[$p['line']->id]) === 1 && $fits($keyRanks[$p['key']]) === 1;
            $out[] = ['line' => $p['line'], 'entry' => $p['entry'], 'key' => $p['key'], 'days' => $p['days'], 'sure' => $sure];
        }
        usort($out, fn (array $a, array $b) => [$a['line']->line_date, $a['line']->id] <=> [$b['line']->line_date, $b['line']->id]);

        return $out;
    }

    /** Transaction and cheque numbers of payments. @param array<string, CashEntry> $entries @return array<string, string> */
    private function references(array $entries): array
    {
        $out = [];
        foreach (['payment' => Payment::class, 'supplier_payment' => SupplierPayment::class] as $type => $model) {
            $ids = array_map(fn (CashEntry $e) => $e->sourceId, array_filter($entries, fn (CashEntry $e) => $e->sourceType === $type));
            foreach (array_chunk($ids, 500) as $chunk) {
                foreach ($model::whereIn('id', $chunk)->whereNotNull('reference')->pluck('reference', 'id') as $id => $ref) {
                    $out[$type.':'.$id] = mb_strtoupper($ref);
                }
            }
        }

        return $out;
    }
}
