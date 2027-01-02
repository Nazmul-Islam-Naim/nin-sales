<?php

namespace App\Domain\Reconciliation;

// spec: 034-bank-reconciliation

use App\Domain\Imports\SheetReader;
use App\Models\Account;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Upload -> choose columns -> save. Only the lines are kept, never the bank's file. */
class StatementService
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    private const FOLDER = 'statements';

    public function __construct(private SheetReader $reader, private AuditService $audit) {}

    /** Bank and mobile accounts; cash has no statement. */
    public static function accounts(): Collection
    {
        return Account::where('is_active', true)->whereIn('type', ['bank', 'mobile'])->orderBy('name')->get(['id', 'name', 'type']);
    }

    /** Reads the file and keeps its rows for the next steps. Returns a token that only this user can use. */
    public function stash(UploadedFile $file, User $by): string
    {
        Gate::forUser($by)->authorize('account.reconcile');
        $disk = Storage::disk('local');
        foreach ($disk->files(self::FOLDER) as $old) {
            if ($disk->lastModified($old) < now()->subDay()->getTimestamp()) {
                $disk->delete($old); // left behind by someone who closed the page
            }
        }
        $rows = [];
        foreach ($this->reader->raw($file->getRealPath(), strtolower($file->getClientOriginalExtension())) as $no => $cells) {
            $rows[$no] = $cells;
        }
        $token = Str::random(40);
        $name = mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), -150);
        $disk->put(self::FOLDER.'/'.$token, json_encode(['user' => $by->id, 'name' => $name, 'rows' => $rows], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));

        return $token;
    }

    /** @return array{name: string, rows: array<int, list<string>>} */
    public function rows(string $token, User $by): array
    {
        Gate::forUser($by)->authorize('account.reconcile');
        $json = preg_match('/^[A-Za-z0-9]{40}$/', $token) ? Storage::disk('local')->get(self::FOLDER.'/'.$token) : null;
        $data = $json ? json_decode($json, true) : null;
        if (! $data || $data['user'] !== $by->id) {
            throw new ReconciliationException('reconciliation.errors.upload_again');
        }

        return $data;
    }

    public function forget(string $token): void
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            Storage::disk('local')->delete(self::FOLDER.'/'.$token);
        }
    }

    /** @param list<array{fingerprint: string}> $lines how many of them this account already has */
    public function known(int $accountId, array $lines): int
    {
        return collect($lines)->pluck('fingerprint')->chunk(500)->sum(fn ($c) => BankStatementLine::where('account_id', $accountId)->whereIn('fingerprint', $c)->count());
    }

    /**
     * @param  array<int, string>  $roles
     * @return array{statement: ?BankStatement, added: int, known: int}
     */
    public function save(int $accountId, string $token, int $header, array $roles, string $order, User $by): array
    {
        $data = $this->rows($token, $by);
        $account = self::accounts()->firstWhere('id', $accountId) ?? throw new ReconciliationException('reconciliation.errors.account');
        if ($missing = StatementParser::missing($roles)) {
            throw new ReconciliationException($missing);
        }
        $lines = StatementParser::parse($data['rows'], $header, $roles, $order)['lines'];
        if ($lines === []) {
            throw new ReconciliationException('reconciliation.errors.no_lines');
        }

        $result = DB::transaction(function () use ($account, $data, $header, $roles, $order, $lines, $by): array {
            Account::whereKey($account->id)->lockForUpdate()->value('id'); // the same file saved twice at once waits here
            $known = collect($lines)->pluck('fingerprint')->chunk(500)->flatMap(fn ($c) => BankStatementLine::where('account_id', $account->id)->whereIn('fingerprint', $c)->lockForUpdate()->pluck('fingerprint'))->flip();
            $new = array_values(array_filter($lines, fn (array $l) => ! $known->has($l['fingerprint'])));
            if (isset($data['rows'][$header])) {
                $format = ['headers' => array_map(StatementParser::norm(...), $data['rows'][$header]), 'roles' => $roles, 'order' => $order];
                DB::table('accounts')->where('id', $account->id)->update(['statement_format' => json_encode($format, JSON_UNESCAPED_UNICODE)]);
            }
            if ($new === []) {
                return ['statement' => null, 'added' => 0, 'known' => count($lines)];
            }
            $dates = array_column($new, 'date');
            $s = BankStatement::create(['account_id' => $account->id, 'file_name' => $data['name'], 'from_date' => min($dates), 'to_date' => max($dates), 'line_count' => count($new), 'created_by' => $by->id]);
            $now = now();
            foreach (array_chunk($new, 500, true) as $chunk) {
                BankStatementLine::insert(array_map(fn (int $i, array $l) => [
                    'bank_statement_id' => $s->id, 'account_id' => $account->id, 'line_date' => $l['date'], 'description' => $l['description'], 'reference' => $l['reference'],
                    'amount_in' => $l['in'], 'amount_out' => $l['out'], 'balance' => $l['balance'], 'position' => $i, 'fingerprint' => $l['fingerprint'], 'created_at' => $now, 'updated_at' => $now,
                ], array_keys($chunk), $chunk));
            }
            $this->audit->record(AuditAction::STATEMENT_ADDED, $s, [], ['account' => $account->name, 'file' => $s->file_name, 'lines' => count($new)]);

            return ['statement' => $s, 'added' => count($new), 'known' => count($lines) - count($new)];
        });
        $this->forget($token);

        return $result;
    }

    /** Removes the lines and their matches. No account entry is touched. */
    public function delete(int $id, User $by): void
    {
        Gate::forUser($by)->authorize('account.reconcile');
        DB::transaction(function () use ($id): void {
            $s = BankStatement::with('account:id,name')->lockForUpdate()->findOrFail($id);
            $this->audit->record(AuditAction::STATEMENT_DELETED, $s, ['account' => $s->account->name, 'file' => $s->file_name, 'lines' => $s->line_count]);
            $s->delete();
        });
    }
}
