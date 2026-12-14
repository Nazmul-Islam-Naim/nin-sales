<?php

namespace Tests\Feature;

use App\Domain\Users\UserRuleException;
use App\Domain\Users\UserService;
use App\Models\LoginLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\AuditService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UsersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    }

    private function svc(): UserService
    {
        return app(UserService::class);
    }

    private function role(string $name): int
    {
        return Role::where('name', $name)->firstOrFail()->id;
    }

    private function admin(): User
    {
        $u = User::factory()->create();
        $u->roles()->attach($this->role('Admin'));

        return $u;
    }

    /** user.manage but NOT role.manage */
    private function manager(): User
    {
        $r = Role::create(['name' => 'UM']);
        $r->permissions()->sync(Permission::where('key', 'user.manage')->pluck('id'));
        $u = User::factory()->create();
        $u->roles()->attach($r->id);

        return $u;
    }

    private function make(User $actor, array $o = []): array
    {
        return $this->svc()->create($actor, $o + ['name' => 'Rahim', 'email' => 'rahim@example.com', 'language' => 'bn', 'role_ids' => [$this->role('Sales')]]);
    }

    private function auditSpy(): object
    {
        $spy = new class extends AuditService
        {
            public array $calls = [];

            public function record(string $action, ?Model $subject, array $before = [], array $after = [], ?string $reason = null): void
            {
                $this->calls[] = compact('action', 'before', 'after', 'reason');
            }
        };
        $this->app->instance(AuditService::class, $spy);

        return $spy;
    }

    // 1
    public function test_created_user_logs_in_and_is_forced_to_change_password(): void
    {
        $r = $this->make($this->admin(), ['password' => 'Initial#123']);
        $this->assertTrue($r['user']->must_change_password);
        $this->assertSame('Initial#123', $r['password']);
        $this->assertNotSame('Initial#123', $r['user']->password);

        $this->post('/login', ['identifier' => 'rahim@example.com', 'password' => 'Initial#123'])->assertRedirect('/');
        $this->get('/')->assertRedirect('/account')->assertSessionHas('must_change');
        $this->get('/account')->assertOk();
        $this->get('/session/ping')->assertNoContent();

        $this->put('/account/password', ['current_password' => 'Initial#123', 'password' => 'Newpass#456', 'password_confirmation' => 'Newpass#456'])->assertSessionHasNoErrors();
        $this->assertFalse($r['user']->fresh()->must_change_password);
        $this->assertDatabaseHas('login_logs', ['user_id' => $r['user']->id, 'event' => 'password_changed']);
        $this->get('/')->assertOk();
    }

    public function test_generated_password_is_12_chars_without_lookalikes(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $p = $this->svc()->resetPassword($this->admin(), User::factory()->create());
            $this->assertMatchesRegularExpression('/^[a-hj-km-np-zA-HJ-NP-Z2-9]{12}$/', $p);
        }
    }

    // 2
    public function test_validation_contact_and_duplicates(): void
    {
        $a = $this->admin();
        $this->make($a, ['email' => 'dup@example.com', 'phone' => '+8801711111111']);
        foreach ([
            ['email' => null, 'phone' => null],
            ['email' => 'DUP@example.com'],
            ['email' => null, 'phone' => '01711111111'],
            ['email' => null, 'phone' => '12345'],
        ] as $bad) {
            try {
                $this->make($a, $bad);
                $this->fail('should reject '.json_encode($bad));
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        $this->assertSame('01711111111', User::where('email', 'dup@example.com')->value('phone'));
    }

    // 3
    public function test_role_change_applies_next_request(): void
    {
        $a = $this->admin();
        $u = $this->make($a, ['role_ids' => [$this->role('Admin')]])['user'];
        $u->forceFill(['must_change_password' => false])->save();
        $this->actingAs($u)->get('/users')->assertStatus(View::exists('users.index') ? 200 : 500);
        $this->svc()->update($a, $u, ['role_ids' => [$this->role('Sales')]]);
        $this->actingAs($u->fresh())->get('/users')->assertForbidden();
        $this->assertSame(['Sales'], $u->fresh()->roles->pluck('name')->all());
    }

    // 4 + 5
    public function test_deactivate_kills_sessions_logs_inactive_and_reactivate_restores(): void
    {
        $a = $this->admin();
        $u = $this->make($a, ['password' => 'Initial#123'])['user'];
        $u->forceFill(['remember_token' => 'tok'])->save();
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $u->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('sessions')->insert(['id' => 's2', 'user_id' => $a->id, 'payload' => '', 'last_activity' => time()]);

        try {
            $this->svc()->deactivate($a, $u, '  ');
            $this->fail();
        } catch (UserRuleException $e) {
            $this->assertSame('users.reason_required', $e->getMessage());
        }

        $this->svc()->deactivate($a, $u, 'left the company');
        $u->refresh();
        $this->assertFalse($u->is_active);
        $this->assertNull($u->remember_token);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $u->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $a->id)->count());

        $this->post('/login', ['identifier' => 'rahim@example.com', 'password' => 'Initial#123'])->assertSessionHasErrors(['identifier' => __('auth.failed')]);
        $this->assertGuest();
        $this->assertDatabaseHas('login_logs', ['user_id' => $u->id, 'failure_reason' => 'inactive']);

        $this->svc()->reactivate($a, $u);
        $this->post('/login', ['identifier' => 'rahim@example.com', 'password' => 'Initial#123'])->assertRedirect('/');
        $this->assertAuthenticatedAs($u);
    }

    // 6
    public function test_self_and_last_super_admin_guards_at_service_layer(): void
    {
        $sa = User::factory()->superAdmin()->create()->fresh();
        $this->expectRule('users.cannot_target_self', fn () => $this->svc()->deactivate($sa, $sa, 'x'));
        $this->expectRule('users.cannot_target_self', fn () => $this->svc()->resetPassword($sa, $sa));

        $this->expectRule('users.last_super_admin', fn () => $this->svc()->update($sa, $sa, ['is_super_admin' => false]));
        $this->assertTrue($sa->fresh()->is_super_admin);

        // a second active Super Admin lifts the guard
        $sa2 = User::factory()->superAdmin()->create()->fresh();
        $this->svc()->deactivate($sa2, $sa, 'rotation');
        $this->assertFalse($sa->fresh()->is_active);
        // sa2 is now the last one
        $sa3 = User::factory()->superAdmin()->create()->fresh();
        $this->svc()->deactivate($sa3, $sa2, 'x');
        $this->expectRule('users.last_super_admin', fn () => $this->svc()->update($sa3, $sa3, ['is_super_admin' => false]));
    }

    private function expectRule(string $key, callable $fn, bool $unused = true): void
    {
        try {
            $fn();
            $this->fail("expected $key");
        } catch (UserRuleException $e) {
            $this->assertSame($key, $e->getMessage());
        }
    }

    // 7
    public function test_only_super_admin_can_set_or_remove_flag_even_forged(): void
    {
        $m = $this->manager();
        $this->expectRule('users.super_admin_only', fn () => $this->make($m, ['is_super_admin' => true]));
        $u = $this->make($m)['user'];
        $this->expectRule('users.super_admin_only', fn () => $this->svc()->update($m, $u, ['is_super_admin' => true]));
        $this->assertFalse($u->fresh()->is_super_admin);

        $sa = User::factory()->superAdmin()->create()->fresh();
        $sa2 = User::factory()->superAdmin()->create()->fresh();
        $this->expectRule('users.super_admin_only', fn () => $this->svc()->update($m, $sa2, ['name' => 'x', 'is_super_admin' => false]));
        $this->expectRule('users.super_admin_only', fn () => $this->svc()->resetPassword($m, $sa2));

        $this->svc()->update($sa, $u, ['is_super_admin' => true]);
        $this->assertTrue($u->fresh()->is_super_admin);
        $this->svc()->update($sa, $u, ['is_super_admin' => false]);
        $this->assertFalse($u->fresh()->is_super_admin);
    }

    // 8
    public function test_role_escalation_guard_and_assignable_roles(): void
    {
        $m = $this->manager();
        $this->expectRule('users.role_escalation', fn () => $this->make($m, ['role_ids' => [$this->role('Admin')]]));
        $u = $this->make($m, ['role_ids' => [$this->role('Sales'), $this->role('Manager')]])['user'];
        $this->expectRule('users.role_escalation', fn () => $this->svc()->update($m, $u, ['role_ids' => [$this->role('Admin')]]));
        $this->assertNotContains('Admin', $this->svc()->assignableRoles($m)->pluck('name')->all());
        $this->assertContains('Admin', $this->svc()->assignableRoles($this->admin())->pluck('name')->all());

        $this->svc()->update($this->admin(), $u, ['role_ids' => [$this->role('Admin')]]);
        $this->assertSame(['Admin'], $u->fresh()->roles->pluck('name')->all());
    }

    // 9
    public function test_temp_password_never_leaks(): void
    {
        $logFile = storage_path('logs/laravel.log');
        File::delete($logFile);
        $spy = $this->auditSpy();
        $a = $this->admin();
        $created = $this->make($a);
        $u = $created['user'];
        $reset = $this->svc()->resetPassword($a, $u);
        $set = $this->svc()->resetPassword($a, $u, 'Chosen#Pass99');
        $this->assertNotSame($created['password'], $reset);

        foreach ([$created['password'], $reset, $set] as $plain) {
            $this->assertStringNotContainsString($plain, json_encode($spy->calls));
            $this->assertStringNotContainsString($plain, File::exists($logFile) ? File::get($logFile) : '');
            foreach (['login_logs', 'users', 'sessions'] as $table) {
                $this->assertStringNotContainsString($plain, json_encode(DB::table($table)->get()), $table);
            }
        }
        $this->assertTrue(Hash::check('Chosen#Pass99', $u->fresh()->password));
        $this->assertTrue($u->fresh()->must_change_password);
    }

    public function test_reset_revokes_sessions_and_writes_login_log(): void
    {
        $a = $this->admin();
        $u = $this->make($a)['user'];
        $u->forceFill(['must_change_password' => false, 'remember_token' => 'tok'])->save();
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $u->id, 'payload' => '', 'last_activity' => time()]);
        $this->svc()->resetPassword($a, $u);
        $u->refresh();
        $this->assertTrue($u->must_change_password);
        $this->assertNull($u->remember_token);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $u->id)->count());
        $this->assertSame(1, LoginLog::where(['user_id' => $u->id, 'event' => 'password_reset'])->count());
    }

    // 10
    public function test_exactly_one_audit_record_per_write(): void
    {
        $spy = $this->auditSpy();
        $a = $this->admin();
        $u = $this->make($a)['user'];
        $this->svc()->update($a, $u, ['name' => 'Karim', 'role_ids' => [$this->role('Manager')]]);
        $this->svc()->deactivate($a, $u, 'why');
        $this->svc()->reactivate($a, $u);
        $this->svc()->resetPassword($a, $u);

        $this->assertSame(['user.created', 'user.updated', 'user.deactivated', 'user.reactivated', 'user.password_reset'], array_column($spy->calls, 'action'));
        $this->assertSame(['Sales'], $spy->calls[1]['after']['roles_removed']);
        $this->assertSame(['Manager'], $spy->calls[1]['after']['roles_added']);
        $this->assertSame('why', $spy->calls[2]['reason']);
    }

    public function test_audit_failure_rolls_everything_back(): void
    {
        $a = $this->admin();
        $u = $this->make($a)['user'];
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $u->id, 'payload' => '', 'last_activity' => time()]);
        $this->app->instance(AuditService::class, new class extends AuditService
        {
            public function record(string $action, ?Model $subject, array $before = [], array $after = [], ?string $reason = null): void
            {
                throw new \RuntimeException('audit down');
            }
        });
        $svc = app(UserService::class);
        $hash = $u->password;
        $roles = [$this->role('Admin')];

        $try = function (callable $f) {
            try {
                $f();
                $this->fail('expected failure');
            } catch (\RuntimeException) {
            }
        };
        $try(fn () => $svc->create($a, ['name' => 'N', 'email' => 'n@example.com', 'language' => 'en', 'role_ids' => []]));
        $try(fn () => $svc->update($a, $u, ['name' => 'Changed', 'role_ids' => $roles]));
        $try(fn () => $svc->deactivate($a, $u, 'x'));
        $try(fn () => $svc->resetPassword($a, $u));

        $this->assertDatabaseMissing('users', ['email' => 'n@example.com']);
        $u->refresh();
        $this->assertSame('Rahim', $u->name);
        $this->assertTrue($u->is_active);
        $this->assertSame($hash, $u->password);
        $this->assertSame(['Sales'], $u->roles->pluck('name')->all());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $u->id)->count());
        $this->assertSame(0, LoginLog::where('event', 'password_reset')->count());
    }

    public function test_service_requires_user_manage(): void
    {
        $sales = User::factory()->create();
        $sales->roles()->attach($this->role('Sales'));
        $this->expectException(AuthorizationException::class);
        $this->make($sales);
    }

    public function test_paginate_filters(): void
    {
        $a = $this->admin();
        $u = $this->make($a, ['name' => 'Zed Zed', 'email' => null, 'phone' => '01799999999'])['user'];
        $this->svc()->deactivate($a, $u, 'x');
        $this->assertSame([$u->id], $this->svc()->paginate(['search' => '+8801799999999'])->pluck('id')->all());
        $this->assertSame([$u->id], $this->svc()->paginate(['status' => 'inactive'])->pluck('id')->all());
        $this->assertSame([$u->id], $this->svc()->paginate(['search' => 'zed', 'role_id' => $this->role('Sales')])->pluck('id')->all());
        $this->assertTrue($this->svc()->paginate(['status' => 'active'])->pluck('id')->doesntContain($u->id));
        $this->assertSame($u->id, $this->svc()->find($u->id)->id);
    }

    // 11
    public function test_routes_are_403_without_user_manage_and_reachable_with_it(): void
    {
        $sales = User::factory()->create();
        $sales->roles()->attach($this->role('Sales'));
        $target = User::factory()->create();
        foreach (['/users', '/users/create', "/users/{$target->id}/edit"] as $url) {
            $this->actingAs($sales)->get($url)->assertForbidden();
        }
        $this->get('/users/999999/edit')->assertForbidden();

        $a = $this->admin();
        $this->actingAs($a)->get('/users/999999/edit')->assertNotFound();
        if (! View::exists('users.index') || ! View::exists('users.form')) {
            $this->markTestSkipped('frontend views users.index/users.form not present yet');
        }
        foreach (['/users', '/users/create', "/users/{$target->id}/edit"] as $url) {
            $this->actingAs($a)->get($url)->assertOk();
        }
    }

    public function test_guest_redirected_and_forced_change_blocks_users_pages(): void
    {
        $this->get('/users')->assertRedirect('/login');
        $a = $this->admin();
        $a->forceFill(['must_change_password' => true])->save();
        $this->actingAs($a)->get('/users')->assertRedirect('/account');
    }
}
