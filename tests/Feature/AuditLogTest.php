<?php

namespace Tests\Feature;

use App\Domain\Audit\AuditEntityLink;
use App\Domain\Audit\AuditQuery;
use App\Domain\Roles\RoleService;
use App\Domain\Users\UserService;
use App\Models\AuditLog;
use App\Models\LoginLog;
use App\Models\Role;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PHPUnit\Framework\Attributes\Group;
use ReflectionClass;
use Tests\TestCase;

/** DatabaseMigrations (not RefreshDatabase): the transaction-required rule needs a real level-0 connection. */
class AuditLogTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    }

    private function svc(): AuditService
    {
        return app(AuditService::class);
    }

    private function superAdmin(): User
    {
        return User::factory()->create(['is_super_admin' => true]);
    }

    private function row(array $o = []): AuditLog
    {
        return AuditLog::create($o + ['action' => 'role.updated', 'entity_type' => 'role', 'entity_id' => 1]);
    }

    // 1
    public function test_record_inserts_one_row_with_user_ip_entity_and_changed_values_only(): void
    {
        $actor = $this->superAdmin();
        $role = Role::create(['name' => 'Tmp']);
        $this->actingAs($actor);

        DB::transaction(fn () => $this->svc()->record('role.updated', $role, ['a' => 1, 'b' => 2, 'gone' => 'x'], ['a' => 1, 'b' => 3, 'new' => 'y'], 'why'));

        $this->assertSame(1, AuditLog::count());
        $log = AuditLog::first();
        $this->assertSame($actor->id, $log->user_id);
        $this->assertSame('role.updated', $log->action);
        $this->assertSame('role', $log->entity_type);
        $this->assertSame($role->id, $log->entity_id);
        $this->assertSame('127.0.0.1', $log->ip_address);
        $this->assertSame('why', $log->reason);
        $this->assertSame(['b' => 2, 'gone' => 'x'], $log->old_values);
        $this->assertSame(['b' => 3, 'new' => 'y'], $log->new_values);
        $this->assertEqualsCanonicalizing(
            [['field' => 'b', 'old' => 2, 'new' => 3], ['field' => 'gone', 'old' => 'x', 'new' => null], ['field' => 'new', 'old' => null, 'new' => 'y']],
            $log->changes,
        );
        $this->assertNotNull($log->user);
    }

    public function test_entity_type_and_system_actor(): void
    {
        DB::transaction(function () {
            $this->svc()->record('backup.downloaded', null);
            $this->svc()->record('user.created', User::factory()->create());
        });
        $this->assertSame(['system', 'user'], AuditLog::orderBy('id')->pluck('entity_type')->all());
        $this->assertNull(AuditLog::first()->user_id);
        $this->assertNull(AuditLog::first()->old_values);
    }

    public function test_within_runs_work_and_record_in_one_transaction(): void
    {
        $role = $this->svc()->within(
            fn () => Role::create(['name' => 'W']),
            'role.created',
            fn (Role $r) => $r,
            [],
            fn (Role $r) => ['name' => $r->name],
        );
        $this->assertSame($role->id, AuditLog::first()->entity_id);

        try {
            $this->svc()->within(fn () => Role::create(['name' => 'W2']), 'x.y', null, [], fn () => throw new \RuntimeException('boom'));
        } catch (\RuntimeException) {
        }
        $this->assertFalse(Role::where('name', 'W2')->exists());
    }

    // 2
    public function test_record_outside_a_transaction_throws(): void
    {
        $this->assertSame(0, DB::transactionLevel());
        $this->expectException(LogicException::class);
        try {
            $this->svc()->record('role.updated', null);
        } finally {
            $this->assertSame(0, AuditLog::count());
        }
    }

    // 3
    public function test_failing_insert_rolls_the_business_change_back(): void
    {
        Schema::drop('audit_logs');

        try {
            app(RoleService::class)->create('Ghost', ['invoice.view']);
            $this->fail('expected the failing audit insert to propagate');
        } catch (QueryException) {
        }

        $this->assertFalse(Role::where('name', 'Ghost')->exists());
        $this->assertSame(0, DB::transactionLevel());
    }

    // 4
    public function test_models_and_mass_writes_are_blocked(): void
    {
        $audit = $this->row();
        $login = LoginLog::create(['identifier' => 'a@b.c', 'success' => true, 'event' => 'login']);

        foreach ([$audit, $login] as $m) {
            $class = $m::class;
            $calls = [
                'update' => fn () => $m->update(['action' => 'x']),
                'dirty save' => function () use ($m) {
                    $m->setAttribute($m instanceof AuditLog ? 'action' : 'identifier', 'zz');
                    $m->save();
                },
                'delete' => fn () => $m->delete(),
                'forceDelete' => fn () => $m->forceDelete(),
                'destroy' => fn () => $class::destroy($m->id),
                'mass update' => fn () => $class::query()->update(['id' => 99]),
                'mass delete' => fn () => $class::query()->delete(),
                'where delete' => fn () => $class::where('id', '>', 0)->delete(),
                'truncate' => fn () => $class::truncate(),
                'increment' => fn () => $class::query()->increment('id'),
            ];
            foreach ($calls as $name => $call) {
                try {
                    $call();
                    $this->fail("$class $name was allowed");
                } catch (LogicException) {
                    $this->assertTrue(true);
                }
            }
            $this->assertSame(1, $class::count(), "$class lost or gained rows");
        }
        $this->assertSame('role.updated', $audit->fresh()->action);
    }

    public function test_no_write_route_or_component_action_exists(): void
    {
        $seen = 0;
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'audit-log')) {
                $seen++;
                $this->assertEmpty(array_diff($route->methods(), ['GET', 'HEAD']), $route->uri().' accepts a write method');
            }
        }
        $this->assertSame(2, $seen);

        $forbidden = '/^(update|save|store|create|edit|destroy|delete.*|remove.*|export.*|download.*)$/i';
        foreach (glob(app_path('Livewire/Audit/*.php')) as $file) {
            $class = 'App\\Livewire\\Audit\\'.basename($file, '.php');
            if (! class_exists($class)) {
                continue; // trait
            }
            foreach ((new ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
                if (str_starts_with($m->class, 'App\\Livewire\\Audit')) {
                    $this->assertDoesNotMatchRegularExpression($forbidden, $m->name, "$class::{$m->name}");
                }
            }
        }
    }

    // 5
    public function test_secrets_are_never_stored(): void
    {
        DB::transaction(fn () => $this->svc()->record('user.created', null,
            ['password' => 'old-secret', 'remember_token' => 'rt1', 'name' => 'a'],
            ['password' => 'new-secret', 'api_token' => 'tok', 'Password_Hash' => 'h', 'name' => 'b',
                'nested' => ['remember_token' => 'rt2', 'ok' => 1]]));

        $log = AuditLog::first();
        $dump = json_encode([$log->old_values, $log->new_values]);
        foreach (['secret', 'rt1', 'rt2', 'tok', 'password', 'token'] as $leak) {
            $this->assertStringNotContainsStringIgnoringCase($leak, $dump);
        }
        $this->assertSame(['name' => 'b', 'nested' => ['ok' => 1]], $log->new_values);
    }

    // 6
    public function test_real_call_sites_write_rows(): void
    {
        $actor = $this->superAdmin();
        $this->actingAs($actor);
        $roles = app(RoleService::class);
        $users = app(UserService::class);

        $role = $roles->create('Clerk', ['invoice.view']);
        $roles->syncPermissions($role, ['invoice.view', 'invoice.create']);
        $made = $users->create($actor, ['name' => 'Rahim', 'email' => 'r@example.com', 'language' => 'bn', 'role_ids' => [$role->id], 'password' => 'Initial#123']);
        $users->resetPassword($actor, $made['user'], 'Another#4567');
        $users->deactivate($actor, $made['user'], 'left');

        $by = fn (string $a) => AuditLog::where('action', $a)->firstOrFail();
        $perm = $by('role.permissions_changed');
        $this->assertSame($role->id, $perm->entity_id);
        $this->assertSame(['invoice.create'], $perm->new_values['added']);
        $this->assertSame($actor->id, $perm->user_id);
        $this->assertSame('user', $by('user.created')->entity_type);
        $this->assertSame('left', $by('user.deactivated')->reason);
        $this->assertSame($made['user']->id, $by('user.password_reset')->entity_id);
        $this->assertNotNull($by('role.created'));

        $dump = AuditLog::all()->toJson();
        foreach (['Initial#123', 'Another#4567'] as $secret) {
            $this->assertStringNotContainsString($secret, $dump);
        }
    }

    public function test_password_change_through_account_page_is_logged(): void
    {
        $u = User::factory()->create(['email' => 'u@example.com']);
        $this->actingAs($u)->put('/account/password', ['current_password' => 'password', 'password' => 'newpass99', 'password_confirmation' => 'newpass99']);

        $log = AuditLog::where('action', 'user.password_changed')->firstOrFail();
        $this->assertSame($u->id, $log->entity_id);
        $this->assertSame($u->id, $log->user_id);
    }

    // 7
    public function test_activity_filters_narrow_results(): void
    {
        $u1 = User::factory()->create();
        $u2 = User::factory()->create();
        $this->row(['user_id' => $u1->id, 'action' => 'role.created', 'entity_id' => 1, 'created_at' => '2026-12-01 10:00:00', 'reason' => '50% off_sale']);
        $this->row(['user_id' => $u2->id, 'action' => 'user.created', 'entity_type' => 'user', 'entity_id' => 2, 'created_at' => '2026-12-05 23:30:00']);
        $this->row(['user_id' => $u2->id, 'action' => 'supplier_return.created', 'entity_type' => 'supplier_return', 'entity_id' => 3, 'created_at' => '2026-12-10 00:00:00', 'reason' => '50 percent']);
        $q = app(AuditQuery::class);
        $ids = fn (array $f) => $q->activity($f)->pluck('entity_id')->sort()->values()->all();

        $this->assertSame([1, 2, 3], $ids([]));
        $this->assertSame([3, 2, 1], $q->activity([])->pluck('entity_id')->all(), 'newest first');
        $this->assertSame([1], $ids(['user_id' => $u1->id]));
        $this->assertSame([2, 3], $ids(['user_id' => (string) $u2->id]));
        $this->assertSame([2], $ids(['from' => '2026-12-02', 'to' => '2026-12-05']), 'to is end of day');
        $this->assertSame([3], $ids(['from' => '2026-12-10']));
        $this->assertSame([1, 2], $ids(['to' => '2026-12-05']));
        $this->assertSame([2], $ids(['action' => 'user.created']));
        $this->assertSame([3], $ids(['action' => 'supplier_return.*']));
        $this->assertSame([2], $ids(['entity_type' => 'user']));
        $this->assertSame([3], $ids(['entity_type' => 'supplier_return', 'entity_id' => 3]));
        $this->assertSame([1], $ids(['q' => '50% off_']));
        $this->assertSame([1, 3], $ids(['q' => '50']));
        $this->assertSame([], $ids(['q' => 'zzz']));
        $this->assertSame(['role', 'supplier_return', 'user'], $q->entityTypes());
        $this->assertTrue($q->activity([])->first()->relationLoaded('user'));
        $this->assertCount(2, $q->activity([], 2)->items());
    }

    public function test_login_filters_narrow_results(): void
    {
        $u = User::factory()->create();
        $mk = fn (array $o) => LoginLog::create($o + ['identifier' => 'x', 'success' => true, 'event' => 'login']);
        $mk(['user_id' => $u->id, 'ip_address' => '10.0.0.1', 'created_at' => '2026-12-01 09:00:00']);
        $mk(['success' => false, 'failure_reason' => 'wrong_password', 'ip_address' => '10.0.0.2', 'created_at' => '2026-12-02 09:00:00']);
        $mk(['success' => false, 'failure_reason' => 'locked', 'ip_address' => '10.0.0.2', 'created_at' => '2026-12-03 23:59:00']);
        $mk(['user_id' => $u->id, 'event' => 'password_reset', 'ip_address' => '10.0.0.3', 'created_at' => '2026-12-04 09:00:00']);
        $q = app(AuditQuery::class);
        $n = fn (array $f) => $q->logins($f)->total();

        $this->assertSame(4, $n([]));
        $this->assertSame(2, $n(['result' => 'success']));
        $this->assertSame(2, $n(['result' => 'failure']));
        $this->assertSame(1, $n(['result' => 'locked']));
        $this->assertSame(1, $n(['event' => 'password_reset']));
        $this->assertSame(2, $n(['user_id' => $u->id]));
        $this->assertSame(2, $n(['ip' => '10.0.0.2']));
        $this->assertSame(2, $n(['from' => '2026-12-02', 'to' => '2026-12-03']));
        $this->assertSame(1, $n(['from' => '2026-12-04']));
        $this->assertTrue($q->logins([])->first()->relationLoaded('user'));
    }

    public function test_entity_link(): void
    {
        $this->assertSame('/roles/4', AuditEntityLink::url('role', 4));
        $this->assertSame('/users/9/edit', AuditEntityLink::url('user', 9));
        $this->assertNull(AuditEntityLink::url('invoice', 9));
        $this->assertNull(AuditEntityLink::url('role', null));
    }

    // 8
    public function test_pages_need_audit_view(): void
    {
        $this->get('/audit-log')->assertRedirect('/login');

        $plain = User::factory()->create();
        $plain->roles()->attach(Role::where('name', 'Sales')->first());
        foreach (['/audit-log', '/audit-log/logins'] as $url) {
            $this->actingAs($plain)->get($url)->assertForbidden();
        }

        $manager = User::factory()->create();
        $manager->roles()->attach(Role::where('name', 'Manager')->first());
        $this->assertTrue($manager->hasPermission('audit.view'));
        foreach (['/audit-log', '/audit-log/logins'] as $url) {
            $this->actingAs($manager)->get($url)->assertOk();
            $this->actingAs($this->superAdmin())->get($url)->assertOk();
        }
    }

    public function test_menu_entry_follows_the_permission(): void
    {
        $plain = User::factory()->create();
        $plain->roles()->attach(Role::where('name', 'Sales')->first());
        $this->actingAs($plain)->get('/')->assertDontSee('href="/audit-log"', false);
        Auth::logout();
        $this->actingAs($this->superAdmin())->get('/')->assertSee('href="/audit-log"', false);
    }

    // 11
    public function test_every_action_string_used_in_code_and_dictionary_is_a_constant(): void
    {
        $all = AuditAction::all();
        $this->assertSame($all, array_values(array_unique($all)));

        $used = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $f) {
            if ($f->getExtension() === 'php' && $f->getFilename() !== 'AuditAction.php') {
                preg_match_all('/->record\(\s*[\'"]([^\'"]+)[\'"]/', file_get_contents($f->getPathname()), $m);
                $used = array_merge($used, $m[1]);
                preg_match_all('/AuditAction::([A-Z_]+)/', file_get_contents($f->getPathname()), $c);
                foreach ($c[1] as $const) {
                    $this->assertTrue(defined(AuditAction::class.'::'.$const), "AuditAction::$const missing");
                }
            }
        }
        $this->assertSame([], array_values(array_diff($used, $all)), 'action literal missing from AuditAction');

        $dict = base_path('docs/specs/data-dictionary.md');
        if (is_file($dict)) {
            $md = file_get_contents($dict);
            $section = substr($md, strpos($md, '### AuditLog'), strpos($md, '### LoginLog') - strpos($md, '### AuditLog'));
            $listed = [];
            foreach (explode("\n", $section) as $line) {
                if (preg_match('/^\| ([^|]+) \|/', $line, $cell)) {
                    preg_match_all('/\b[a-z_]+\.[a-z_]+\b/', $cell[1], $keys);
                    $listed = array_merge($listed, $keys[0]);
                }
            }
            $this->assertGreaterThan(30, count($listed));
            $this->assertSame([], array_values(array_diff($listed, $all)), 'dictionary action missing from AuditAction');
        }

        $grouped = AuditAction::grouped();
        $this->assertContains('role.permissions_changed', $grouped['role']);
        $this->assertContains('supplier_return.created', $grouped['supplier_return']);
        $this->assertCount(count($all), array_merge(...array_values($grouped)));
    }

    // 10
    #[Group('slow')]
    public function test_pages_stay_fast_with_100000_rows(): void
    {
        $u = User::factory()->create();
        $actions = ['invoice.voided', 'role.updated', 'stock.adjusted', 'user.created'];
        for ($i = 0; $i < 200; $i++) {
            $rows = [];
            for ($j = 0; $j < 500; $j++) {
                $n = $i * 500 + $j;
                $rows[] = [
                    'user_id' => $u->id, 'action' => $actions[$n % 4], 'entity_type' => 'type'.($n % 50), 'entity_id' => $n,
                    'reason' => 'r'.$n, 'created_at' => date('Y-m-d H:i:s', 1_700_000_000 + $n * 60),
                ];
            }
            DB::table('audit_logs')->insert($rows);
        }
        $this->assertSame(100000, AuditLog::count());

        $plans = [
            'recent' => DB::select('EXPLAIN QUERY PLAN select * from audit_logs order by created_at desc, id desc limit 100'),
            'action' => DB::select("EXPLAIN QUERY PLAN select * from audit_logs where action = 'role.updated' order by created_at desc limit 100"),
            'entity' => DB::select("EXPLAIN QUERY PLAN select * from audit_logs where entity_type = 'type7' and entity_id = 7"),
            'user' => DB::select('EXPLAIN QUERY PLAN select * from audit_logs where user_id = 1 order by created_at desc limit 100'),
        ];
        foreach ($plans as $name => $plan) {
            $this->assertStringContainsString('INDEX', strtoupper(implode(' ', array_column($plan, 'detail'))), "$name query does not use an index");
        }

        $q = app(AuditQuery::class);
        $t = microtime(true);
        $page = $q->activity(['entity_type' => 'type7', 'from' => '2023-11-14']);
        $q->activity([]);
        $q->activity(['action' => 'user.*']);
        $this->assertLessThan(1.0, (microtime(true) - $t) / 3, 'average page query over 1s');
        $this->assertGreaterThan(0, $page->total());
    }
}
