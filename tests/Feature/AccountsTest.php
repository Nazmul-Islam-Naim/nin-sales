<?php

namespace Tests\Feature;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Accounts\AccountBalanceSource;
use App\Domain\Accounts\AccountBalanceSourceRegistry;
use App\Domain\Accounts\AccountRuleException;
use App\Domain\Accounts\AccountService;
use App\Domain\Accounts\CashEntry;
use App\Domain\Accounts\TransferService;
use App\Models\Account;
use App\Models\AccountTransfer;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\AuditService;
use App\Support\Permissions;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/** Stand-in for the collection, payment and expense sources of later specs. */
class FakeAccountSource implements AccountBalanceSource
{
    public function __construct(private string $in, private string $out, private bool $activity = true) {}

    public function totals(array $ids, ?Carbon $until = null): array
    {
        return array_fill_keys($ids, ['in' => $this->in, 'out' => $this->out]);
    }

    public function hasActivity(int $accountId): bool
    {
        return $this->activity;
    }

    public function entries(array $ids, Carbon $from, Carbon $to): iterable
    {
        $d = Carbon::parse('2026-03-10');
        foreach ($ids as $id) {
            if ($d->between($from, $to)) {
                yield new CashEntry($id, $d, $d->copy(), 'fake', $this->in, $this->out, 'fake', 1);
            }
        }
    }
}

class FailingAudit extends AuditService
{
    public function record(string $action, ?Model $subject, array $before = [], array $after = [], ?string $reason = null): void
    {
        throw new \RuntimeException('audit down');
    }
}

class AccountsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    }

    /** @param list<string> $keys */
    private function userWith(array $keys): User
    {
        $u = User::factory()->create();
        $r = Role::create(['name' => 'r'.uniqid()]);
        $r->permissions()->sync(Permission::whereIn('key', $keys)->pluck('id'));
        $u->roles()->attach($r);
        Permissions::flush();

        return $u;
    }

    private function boss(): User
    {
        return $this->userWith(['account.view', 'account.manage', 'account.transfer']);
    }

    private function accounts(): AccountService
    {
        return app(AccountService::class);
    }

    private function transfers(): TransferService
    {
        return app(TransferService::class);
    }

    private function cash(): Account
    {
        return Account::where('type', 'cash')->firstOrFail();
    }

    private function bank(string $name = 'DBBL', string $opening = '0', ?User $by = null): Account
    {
        return $this->accounts()->create(['name' => $name, 'type' => 'bank', 'opening_balance' => $opening], $by ?? $this->boss());
    }

    private function transfer(Account $from, Account $to, string $amount, User $by, string $date = '2026-03-01'): array
    {
        return $this->transfers()->create(['from_account_id' => $from->id, 'to_account_id' => $to->id, 'amount' => $amount, 'transfer_date' => $date], $by);
    }

    private function bal(Account $a): string
    {
        return app(AccountBalance::class)->for([$a->id])[$a->id]['balance'];
    }

    public function test_exactly_one_protected_default_cash_is_seeded(): void
    {
        $this->assertSame(1, Account::count());
        $c = $this->cash();
        $this->assertTrue($c->is_default && $c->is_active);
        $u = $this->boss();

        $this->expectException(AccountRuleException::class);
        $this->accounts()->delete($c, $u);
    }

    public function test_cash_cannot_be_deactivated_or_lose_type_or_default(): void
    {
        $u = $this->boss();
        $c = $this->cash();
        foreach ([fn () => $this->accounts()->setActive($c, false, $u), fn () => $this->accounts()->update($c, ['is_active' => false], null, $u)] as $try) {
            try {
                $try();
                $this->fail('should be protected');
            } catch (AccountRuleException $e) {
                $this->assertSame('accounts.errors.cash_protected', $e->getMessage());
            }
        }
        $this->accounts()->update($c, ['name' => 'Shop cash', 'type' => 'bank', 'is_default' => false, 'opening_balance' => '10'], null, $u);
        $c->refresh();
        $this->assertSame(['cash', true, 'Shop cash'], [$c->type, $c->is_default, $c->name]);
        $this->assertSame(1, Account::where('type', 'cash')->count());
    }

    public function test_migration_seed_is_idempotent(): void
    {
        $m = require database_path('migrations/2026_12_19_000001_create_accounts_tables.php');
        DB::statement('drop table account_transfers');
        DB::statement('drop table accounts');
        $m->up();
        $m->down();
        $m->up();
        $this->assertSame(1, Account::where('type', 'cash')->where('is_default', true)->count());
    }

    public function test_create_bank_account_names_unique_and_bank_only(): void
    {
        $u = $this->boss();
        $b = $this->accounts()->create(['name' => 'City Bank', 'type' => 'bank', 'bank_name' => 'City', 'account_no' => '123', 'opening_balance' => '2500.50', 'opening_date' => '2026-01-01'], $u);
        $this->assertSame('2500.50', $b->opening_balance);
        $this->assertSame('2500.50', $this->bal($b));
        $this->assertSame(1, AuditLog::where('action', 'account.created')->count());

        foreach (['city bank', 'Cash'] as $dup) {
            try {
                $this->accounts()->create(['name' => $dup, 'type' => 'bank'], $u);
                $this->fail('duplicate accepted');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('name', $e->errors());
            }
        }
        $this->expectException(ValidationException::class);
        $this->accounts()->create(['name' => 'Second cash', 'type' => 'cash'], $u);
    }

    public function test_balance_with_fake_sources(): void
    {
        $b = $this->bank('B', '1000');
        $this->assertSame('1000.00', $this->bal($b));
        app(AccountBalanceSourceRegistry::class)->register(new FakeAccountSource('1000.00', '400.00'));
        $this->assertSame('1600.00', $this->bal($b));
        $row = app(AccountBalance::class)->for([$b->id])[$b->id];
        $this->assertSame(['opening' => '1000.00', 'in' => '1000.00', 'out' => '400.00', 'balance' => '1600.00'], $row);
    }

    public function test_transfer_moves_money_and_total_is_unchanged(): void
    {
        $u = $this->boss();
        $cash = $this->cash();
        $this->accounts()->update($cash, ['opening_balance' => '2000'], null, $u);
        $bank = $this->bank('B', '300', $u);
        $before = bcadd($this->bal($cash), $this->bal($bank), 2);

        $r = $this->transfer($cash, $bank, '500', $u);

        $this->assertNull($r['warning']);
        $this->assertSame('TRF-000001', $r['transfer']->transfer_no);
        $this->assertSame('1500.00', $this->bal($cash));
        $this->assertSame('800.00', $this->bal($bank));
        $this->assertSame($before, bcadd($this->bal($cash), $this->bal($bank), 2));
        $this->assertSame('TRF-000002', $this->transfer($cash, $bank, '1', $u)['transfer']->transfer_no);
        $this->assertSame(1, AuditLog::where('action', 'transfer.created')->where('entity_id', $r['transfer']->id)->count());
    }

    public function test_invalid_transfers_are_rejected(): void
    {
        $u = $this->boss();
        $cash = $this->cash();
        $bank = $this->bank('B', '0', $u);
        $off = $this->bank('Off', '0', $u);
        $this->accounts()->setActive($off, false, $u);

        $cases = [
            'to_account_id' => [$cash->id, $cash->id, '5'],
            'amount' => [$cash->id, $bank->id, '0'],
            'amount ' => [$cash->id, $bank->id, '-5'],
            'amount  ' => [$cash->id, $bank->id, '1.234'],
            'to_account_id ' => [$cash->id, $off->id, '5'],
            'from_account_id' => [$off->id, $bank->id, '5'],
        ];
        foreach ($cases as $field => [$f, $t, $amt]) {
            try {
                $this->transfers()->create(['from_account_id' => $f, 'to_account_id' => $t, 'amount' => $amt, 'transfer_date' => '2026-03-01'], $u);
                $this->fail("accepted $field");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey(trim($field), $e->errors());
            }
        }
        try {
            $this->transfers()->create(['from_account_id' => $cash->id, 'to_account_id' => $bank->id, 'amount' => '5'], $u);
            $this->fail('date missing');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('transfer_date', $e->errors());
        }
        $this->assertSame(0, AccountTransfer::count());
    }

    public function test_negative_origin_warns_but_saves(): void
    {
        $u = $this->boss();
        $bank = $this->bank('B', '0', $u);
        $r = $this->transfer($this->cash(), $bank, '50', $u);
        $this->assertSame('accounts.warnings.negative_balance', $r['warning']);
        $this->assertSame('-50.00', $this->bal($this->cash()));
        $this->assertSame(1, AccountTransfer::count());

        $p = $this->transfers()->preview($this->cash()->id, $bank->id, '10');
        $this->assertSame(['from' => ['balance' => '-50.00', 'after' => '-60.00'], 'to' => ['balance' => '50.00', 'after' => '60.00'], 'would_go_negative' => true], $p);
    }

    public function test_void_excludes_from_balance_keeps_reason_and_cannot_repeat(): void
    {
        $u = $this->boss();
        $bank = $this->bank('B', '0', $u);
        $t = $this->transfer($this->cash(), $bank, '70', $u)['transfer'];

        $v = $this->transfers()->void($t, 'wrong account', $u);
        $this->assertSame(['void', 'wrong account', $u->id], [$v->status, $v->void_reason, $v->voided_by]);
        $this->assertNotNull($v->voided_at);
        $this->assertSame('0.00', $this->bal($bank));
        $this->assertSame('0.00', $this->bal($this->cash()));
        $this->assertSame(1, AuditLog::where('action', 'transfer.voided')->count());
        $this->assertSame('wrong account', $this->transfers()->find($t->id)->void_reason);

        try {
            $this->transfers()->void($t, 'again', $u);
            $this->fail('voided twice');
        } catch (AccountRuleException $e) {
            $this->assertSame('accounts.errors.already_void', $e->getMessage());
        }
        $this->assertSame(1, AuditLog::where('action', 'transfer.voided')->count());

        $t2 = $this->transfer($this->cash(), $bank, '5', $u)['transfer'];
        $this->expectException(ValidationException::class);
        $this->transfers()->void($t2, '  ', $u);
    }

    public function test_transfers_have_no_edit_or_delete_path(): void
    {
        foreach (Route::getRoutes() as $r) {
            if (! str_starts_with($r->uri(), 'accounts')) {
                continue;
            }
            $this->assertSame(['GET', 'HEAD'], $r->methods(), $r->uri());
            $this->assertDoesNotMatchRegularExpression('#transfers/.*(edit|delete|destroy|update)#', $r->uri());
        }
        $methods = array_map(fn (ReflectionMethod $m) => $m->name, (new ReflectionClass(TransferService::class))->getMethods(ReflectionMethod::IS_PUBLIC));
        $this->assertSame([], preg_grep('/^(update|edit|delete|destroy|remove|save)/i', $methods));
        $this->assertSame(['__construct', 'create', 'void', 'preview', 'search', 'find'], $methods);
        $acct = array_map(fn (ReflectionMethod $m) => $m->name, (new ReflectionClass(AccountService::class))->getMethods(ReflectionMethod::IS_PUBLIC));
        $this->assertSame([], preg_grep('/transfer/i', $acct));
    }

    public function test_forced_audit_failure_rolls_back_everything(): void
    {
        $u = $this->boss();
        $bank = $this->bank('B', '0', $u);
        $t = $this->transfer($this->cash(), $bank, '10', $u)['transfer'];
        $this->app->instance(AuditService::class, new FailingAudit);
        $counter = DB::table('counters')->where('name', 'transfer')->value('value');

        $tries = [
            fn () => $this->accounts()->create(['name' => 'X', 'type' => 'bank'], $u),
            fn () => $this->accounts()->update($bank, ['name' => 'Renamed'], null, $u),
            fn () => $this->accounts()->setActive($bank, false, $u),
            fn () => $this->transfers()->create(['from_account_id' => $this->cash()->id, 'to_account_id' => $bank->id, 'amount' => '5', 'transfer_date' => '2026-03-02'], $u),
            fn () => $this->transfers()->void($t, 'oops', $u),
        ];
        foreach ($tries as $try) {
            try {
                $try();
                $this->fail('audit failure swallowed');
            } catch (\RuntimeException $e) {
                $this->assertSame('audit down', $e->getMessage());
            }
        }
        $this->assertSame(1, Account::where('type', 'bank')->count());
        $this->assertTrue($bank->fresh()->is_active);
        $this->assertSame('B', $bank->fresh()->name);
        $this->assertSame(1, AccountTransfer::count());
        $this->assertSame('active', $t->fresh()->status);
        $this->assertSame($counter, DB::table('counters')->where('name', 'transfer')->value('value'));
    }

    public function test_opening_change_with_activity_needs_reason_and_is_audited(): void
    {
        $u = $this->boss();
        $bank = $this->bank('B', '100', $u);

        // no activity yet: no reason needed
        $this->accounts()->update($bank, ['opening_balance' => '150'], null, $u);
        $this->transfer($this->cash(), $bank, '10', $u);

        try {
            $this->accounts()->update($bank, ['opening_balance' => '999'], '', $u);
            $this->fail('reason skipped');
        } catch (ValidationException $e) {
            $this->assertSame(['opening_reason'], array_keys($e->errors()));
        }
        $this->assertSame('150.00', $bank->fresh()->opening_balance);

        $this->accounts()->update($bank, ['opening_balance' => '999'], 'bank statement', $u);
        $log = AuditLog::where('action', 'account.updated')->latest('id')->firstOrFail();
        $this->assertSame('bank statement', $log->reason);
        $this->assertSame('150.00', $log->old_values['opening_balance']);
        $this->assertSame('999.00', $log->new_values['opening_balance']);
    }

    public function test_activity_blocks_delete_but_deactivate_works_and_hides_from_picker(): void
    {
        $u = $this->boss();
        $a = $this->bank('Used', '0', $u);
        $free = $this->bank('Free', '0', $u);
        app(AccountBalanceSourceRegistry::class)->register(new FakeAccountSource('0.00', '0.00', true));

        try {
            $this->accounts()->delete($a, $u);
            $this->fail('deleted with activity');
        } catch (AccountRuleException $e) {
            $this->assertSame('accounts.errors.has_activity', $e->getMessage());
        }
        $this->assertNull(Account::onlyTrashed()->first());

        $this->accounts()->setActive($a, false, $u);
        $this->assertNotContains($a->id, $this->accounts()->picker()->pluck('id')->all());
        $this->assertContains($this->cash()->id, $this->accounts()->picker()->pluck('id')->all());
        $this->assertSame([$a->id], $this->accounts()->list(['active' => false])->pluck('id')->all());
        $this->assertSame(1, AuditLog::where('action', 'account.deactivated')->count());

        // without activity: soft delete (fresh registry has only transfers)
        $this->app->instance(AccountBalanceSourceRegistry::class, tap(new AccountBalanceSourceRegistry, fn ($r) => $r->register(new \App\Domain\Accounts\TransferSource)));
        $this->app->forgetInstance(AccountService::class);
        $this->app->forgetInstance(AccountBalance::class);
        $this->accounts()->delete($free, $u);
        $this->assertSoftDeleted('accounts', ['id' => $free->id]);
        $this->assertNotContains($free->id, $this->accounts()->picker()->pluck('id')->all());
        $this->assertSame(1, AuditLog::where('action', 'account.deleted')->count());
    }

    public function test_history_closing_equals_balance_and_skips_void(): void
    {
        $u = $this->boss();
        $cash = $this->cash();
        $bank = $this->bank('B', '100', $u);
        $this->transfer($cash, $bank, '30', $u, '2026-03-05');
        $gone = $this->transfer($bank, $cash, '99', $u, '2026-03-06')['transfer'];
        $this->transfers()->void($gone, 'mistake', $u);
        $this->transfer($cash, $bank, '20', $u, '2026-03-20');
        app(AccountBalanceSourceRegistry::class)->register(new FakeAccountSource('1000.00', '400.00'));

        $h = $this->accounts()->history($bank, Carbon::parse('2026-03-01'), Carbon::parse('2026-03-31'));
        $this->assertSame($this->bal($bank), $h['closing']);
        $this->assertSame('750.00', $h['closing']); // 100 + 30 + 20 + 600
        $this->assertCount(3, $h['rows']);
        $this->assertSame('100.00', $h['opening']);
        $this->assertSame($h['closing'], end($h['rows'])['running']);

        $late = $this->accounts()->history($bank, Carbon::parse('2026-03-15'), Carbon::parse('2026-03-31'));
        $this->assertSame('730.00', $late['opening']); // 100 + 30 + 1000 - 400 (fake on 03-10)
        $this->assertCount(1, $late['rows']);
        $this->assertSame(
            app(AccountBalance::class)->for([$bank->id], Carbon::parse('2026-03-10'))[$bank->id]['balance'],
            $this->accounts()->history($bank, Carbon::parse('2026-03-01'), Carbon::parse('2026-03-10'))['closing'],
        );
    }

    public function test_every_registered_source_runs_entries_and_totals(): void
    {
        $u = $this->boss();
        $bank = $this->bank('B', '0', $u);
        $this->transfer($this->cash(), $bank, '5', $u);
        $ids = [$this->cash()->id, $bank->id];
        $from = Carbon::parse('2026-01-01');
        $to = Carbon::parse('2026-12-31');

        $sources = app(AccountBalanceSourceRegistry::class)->all();
        $this->assertNotEmpty($sources);
        foreach ($sources as $s) {
            $entries = iterator_to_array($s->entries($ids, $from, $to), false);
            foreach ($entries as $e) {
                $this->assertInstanceOf(CashEntry::class, $e);
                $this->assertContains($e->accountId, $ids); // every row carries an account id
                $this->assertTrue($e->in === '0.00' xor $e->out === '0.00');
            }
            $this->assertCount(2, $s->totals($ids));
        }
        $this->assertCount(2, iterator_to_array($sources[0]->entries($ids, $from, $to), false));
    }

    public function test_permissions_are_enforced_in_services(): void
    {
        $viewer = $this->userWith(['account.view']);
        $manager = $this->userWith(['account.manage']);
        $bank = $this->bank();
        foreach ([
            fn () => $this->accounts()->create(['name' => 'Z', 'type' => 'bank'], $viewer),
            fn () => $this->accounts()->delete($bank, $viewer),
            fn () => $this->transfers()->create(['from_account_id' => 1, 'to_account_id' => $bank->id, 'amount' => '1', 'transfer_date' => '2026-03-01'], $manager),
        ] as $try) {
            try {
                $try();
                $this->fail('allowed');
            } catch (AuthorizationException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_routes_require_permission_and_login(): void
    {
        $a = $this->bank();
        $this->get('/accounts')->assertRedirect('/login');
        $viewer = $this->userWith(['account.view']);
        $none = $this->userWith([]);

        foreach (['/accounts', "/accounts/{$a->id}"] as $url) {
            $this->actingAs($none)->get($url)->assertForbidden();
        }
        foreach (['/accounts/create', "/accounts/{$a->id}/edit", '/accounts/transfers'] as $url) {
            $this->actingAs($viewer)->get($url)->assertForbidden();
        }
        $this->assertSame(
            ['accounts.index', 'accounts.create', 'transfers.index', 'accounts.edit', 'accounts.show'],
            collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'accounts'))->map->getName()->values()->all(),
        );
    }
}
