<?php

namespace Tests\Feature;

use App\Domain\Roles\RoleInUseException;
use App\Domain\Roles\RoleService;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\AuditService;
use App\Support\Permissions;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class RolesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    }

    private function userWith(string ...$roles): User
    {
        $u = User::factory()->create();
        $u->roles()->attach(Role::whereIn('name', $roles)->pluck('id'));

        return $u;
    }

    private function keys(string $role): array
    {
        return Role::where('name', $role)->firstOrFail()->permissions()->pluck('key')->all();
    }

    private function service(): RoleService
    {
        return app(RoleService::class);
    }

    // 1
    public function test_seeding_is_complete_and_idempotent(): void
    {
        $screens = $this->screenKeys();
        $this->assertSame([], array_diff($screens, Permission::pluck('key')->all()));
        $this->assertEqualsCanonicalizing(['Admin', 'Manager', 'Sales', 'Accountant', 'Delivery'], Role::pluck('name')->all());
        $this->assertTrue(Role::where('is_system', false)->doesntExist());

        $perms = Permission::count();
        $pivot = DB::table('role_permission')->count();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $this->assertSame($perms, Permission::count());
        $this->assertSame(5, Role::count());
        $this->assertSame($pivot, DB::table('role_permission')->count());
    }

    public function test_default_matrix(): void
    {
        $this->assertEqualsCanonicalizing(Permission::pluck('key')->all(), $this->keys('Admin'));
        $manager = $this->keys('Manager');
        foreach (['user.manage', 'role.manage', 'settings.manage', 'salary.view', 'owner.manage', 'report.profit'] as $k) {
            $this->assertNotContains($k, $manager);
        }
        foreach (['invoice.void', 'import.run', 'audit.view', 'settings.printer'] as $k) {
            $this->assertContains($k, $manager);
        }
        $sales = $this->keys('Sales');
        $this->assertNotContains('product.view_cost', $sales);
        $this->assertNotContains('report.profit', $sales);
        $this->assertContains('invoice.change_price', $sales);
        $this->assertContains('payment.create', $this->keys('Accountant'));
        $this->assertEqualsCanonicalizing(['delivery.view', 'delivery.update', 'trip.view', 'dashboard.view'], $this->keys('Delivery'));
    }

    // 2: keys used by docs/screens.md and by code must be seeded
    public function test_every_used_key_is_seeded(): void
    {
        $seeded = array_keys(PermissionSeeder::KEYS);
        $this->assertSame([], array_diff($this->screenKeys(), $seeded), 'screens.md keys missing from seeder');

        $used = [];
        $files = array_merge(
            $this->files(base_path('app')), $this->files(base_path('resources')), [base_path('config/navigation.php')],
            $this->files(base_path('routes')),
        );
        foreach ($files as $f) {
            $src = file_get_contents($f);
            preg_match_all('/(?:@?can|cannot|authorize|allows|hasPermission)\(\s*[\'"]([a-z_]+\.[a-z_]+)[\'"]/', $src, $a);
            preg_match_all('/[\'"]can:([a-z_]+\.[a-z_]+)[\'"]/', $src, $b);
            preg_match_all('/[\'"]permission[\'"]\s*=>\s*[\'"]([a-z_]+\.[a-z_]+)[\'"]/', $src, $c);
            foreach (array_merge($a[1], $b[1], $c[1]) as $k) {
                $used[$k][] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $f);
            }
        }
        $missing = array_diff_key($used, array_flip($seeded));
        $this->assertSame([], $missing, 'permission keys used in code but not seeded');
    }

    // 3
    public function test_super_admin_passes_everything_including_future_keys(): void
    {
        $su = User::factory()->superAdmin()->create();
        $this->assertTrue(Gate::forUser($su)->allows('role.manage'));
        $this->assertTrue(Gate::forUser($su)->allows('future.thing'));
        $this->assertTrue($su->hasPermission('anything.new'));

        $plain = User::factory()->create();
        $this->assertFalse(Gate::forUser($plain)->allows('role.manage'));
        $this->assertFalse(Gate::forUser($plain)->allows('future.thing'));
        $this->assertSame([], Permissions::for($plain));
    }

    // 4, 5
    public function test_role_routes_need_role_manage(): void
    {
        $this->get('/roles')->assertRedirect('/login');
        $this->actingAs($this->userWith('Sales'))->get('/roles')->assertForbidden();
        $this->actingAs($this->userWith('Delivery'))->get('/roles/create')->assertForbidden();
        $this->actingAs($this->userWith('Manager'))->get('/roles/1')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/roles')->assertForbidden();
        $this->actingAs($this->userWith('Sales'))->getJson('/roles')->assertForbidden()->assertJsonStructure(['message']);
    }

    public function test_role_routes_for_permitted_user(): void
    {
        foreach (['roles.index', 'roles.edit'] as $v) {
            if (! View::exists($v)) {
                $this->markTestSkipped("view $v is built by the frontend");
            }
        }
        $admin = $this->userWith('Admin');
        $custom = $this->service()->create('Temp', ['invoice.view']);
        $this->actingAs($admin)->get('/roles')->assertOk();
        $this->actingAs($admin)->get('/roles/create')->assertOk();
        $this->actingAs($admin)->get('/roles/'.$custom->id)->assertOk();
        $this->actingAs($admin)->get('/roles/9999')->assertNotFound();
        $this->service()->delete($custom);
        $this->actingAs($admin)->get('/roles/'.$custom->id)->assertNotFound();
    }

    public function test_403_renders_plain_view_without_exception_text(): void
    {
        if (! View::exists('errors.403')) {
            $this->markTestSkipped('view errors.403 is built by the frontend');
        }
        $this->actingAs($this->userWith('Sales'))->get('/roles')->assertForbidden()->assertDontSee('This action is unauthorized');
    }

    // 6: permission change effective on the next request
    public function test_permission_change_applies_next_request(): void
    {
        $role = $this->service()->create('Cost viewer', ['dashboard.view']);
        $u = User::factory()->create();
        $u->roles()->attach($role->id);
        $this->actingAs($u);
        $this->assertFalse($u->hasPermission('product.view_cost'));

        $this->service()->syncPermissions($role, ['dashboard.view', 'product.view_cost']);
        $this->assertTrue($u->hasPermission('product.view_cost'));

        // next real request: a new Request object re-reads
        $this->get('/account');
        $this->assertTrue(Gate::allows('product.view_cost'));
        DB::table('role_permission')->where('role_id', $role->id)->delete();
        $this->get('/account');
        $this->assertFalse(Gate::allows('product.view_cost'));
    }

    // 7
    public function test_two_roles_give_union(): void
    {
        $u = $this->userWith('Sales', 'Delivery');
        $keys = Permissions::for($u);
        $this->assertEqualsCanonicalizing(array_values(array_unique(array_merge($this->keys('Sales'), $this->keys('Delivery')))), $keys);
        $this->assertTrue($u->hasPermission('delivery.update'));
        $this->assertTrue($u->hasPermission('invoice.create'));
    }

    public function test_soft_deleted_role_grants_nothing(): void
    {
        $role = $this->service()->create('Gone', ['invoice.view']);
        $u = User::factory()->create();
        $u->roles()->attach($role->id);
        $role->delete();
        Permissions::flush();
        $this->assertFalse($u->fresh()->hasPermission('invoice.view'));
    }

    // 8
    public function test_delete_rules(): void
    {
        $default = Role::where('name', 'Sales')->first();
        try {
            $this->service()->delete($default);
            $this->fail('default role deleted');
        } catch (RoleInUseException $e) {
            $this->assertSame('roles.cannot_delete_system', $e->getMessage());
        }

        $used = $this->service()->create('Used', []);
        User::factory()->create()->roles()->attach($used->id);
        try {
            $this->service()->delete($used);
            $this->fail('role in use deleted');
        } catch (RoleInUseException $e) {
            $this->assertSame('roles.cannot_delete_in_use', $e->getMessage());
        }

        $free = $this->service()->create('Free', []);
        $this->service()->delete($free);
        $this->assertSoftDeleted('roles', ['id' => $free->id]);
        $this->assertNotContains('Free', $this->service()->list()->pluck('name')->all());
        $this->service()->create('Free', []); // name is reusable after soft delete
    }

    // 9
    public function test_admin_role_is_read_only(): void
    {
        $admin = Role::where('name', 'Admin')->first();
        $this->expectException(DomainException::class);
        try {
            $this->service()->syncPermissions($admin, ['invoice.view']);
        } finally {
            $this->assertSame(Permission::count(), $admin->permissions()->count());
        }
    }

    public function test_admin_role_cannot_be_renamed(): void
    {
        $this->expectException(DomainException::class);
        $this->service()->rename(Role::where('name', 'Admin')->first(), 'Boss');
    }

    public function test_default_role_can_be_renamed_and_seeder_does_not_duplicate(): void
    {
        $sales = Role::where('name', 'Sales')->first();
        $this->service()->rename($sales, 'Counter');
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $this->assertSame(5, Role::count());
        $this->assertSame('Counter', $sales->fresh()->name);
    }

    // 10
    public function test_sync_writes_audit_in_same_transaction(): void
    {
        $role = $this->service()->create('Audited', ['invoice.view', 'invoice.create']);
        $calls = [];
        $this->mock(AuditService::class, function ($m) use (&$calls) {
            $m->shouldReceive('record')->andReturnUsing(function (...$args) use (&$calls) {
                $calls[] = [$args, DB::transactionLevel()];
            });
        });

        $this->service()->syncPermissions($role, ['invoice.create', 'invoice.void']);

        $this->assertCount(1, $calls);
        [$args, $level] = $calls[0];
        $this->assertGreaterThan(0, $level);
        $this->assertSame('role.permissions_changed', $args[0]);
        $this->assertSame($role->id, $args[1]->id);
        $this->assertEqualsCanonicalizing(['invoice.create', 'invoice.view'], $args[2]['keys']);
        $this->assertSame(['invoice.void'], $args[3]['added']);
        $this->assertSame(['invoice.view'], $args[3]['removed']);
        $this->assertNull($args[4]);
    }

    public function test_sync_rolls_back_when_audit_fails(): void
    {
        $role = $this->service()->create('Rollback', ['invoice.view']);
        $this->mock(AuditService::class, fn ($m) => $m->shouldReceive('record')->andThrow(new \RuntimeException('audit down')));
        try {
            $this->service()->syncPermissions($role, ['invoice.void']);
        } catch (\RuntimeException) {
        }
        $this->assertSame(['invoice.view'], $role->permissions()->pluck('key')->all());
    }

    public function test_validation_and_find_and_list(): void
    {
        foreach (['', '   ', str_repeat('x', 61), 'Sales'] as $bad) {
            try {
                $this->service()->create($bad, []);
                $this->fail("accepted '$bad'");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('name', $e->errors());
            }
        }
        $this->expectValidation(fn () => $this->service()->create('Ok', ['nope.key']), 'keys');
        $this->expectValidation(fn () => $this->service()->rename(Role::where('name', 'Sales')->first(), 'Manager'), 'name');
        $this->service()->rename(Role::where('name', 'Sales')->first(), 'Sales'); // own name is fine

        $role = $this->service()->create('Fresh', ['invoice.view', 'invoice.create']);
        User::factory()->create()->roles()->attach($role->id);
        $this->assertSame(['invoice.create', 'invoice.view'], $this->service()->find($role->id)->permission_keys);
        $row = $this->service()->list()->firstWhere('name', 'Fresh');
        $this->assertSame([2, 1, false], [$row->permissions_count, $row->users_count, $row->is_system]);
    }

    public function test_catalogue_groups_and_flags_sensitive(): void
    {
        $c = Permissions::catalogue();
        $this->assertTrue($c->has('invoice'));
        $byKey = $c->flatten(1)->keyBy('key');
        foreach (['product.view_cost', 'invoice.change_price', 'stock.adjust', 'retailer.credit_limit', 'invoice.void', 'payment.reverse', 'salary.view', 'account.view', 'owner.manage', 'user.manage', 'role.manage'] as $k) {
            $this->assertTrue($byKey[$k]['sensitive'], $k);
        }
        foreach (['invoice.view', 'dashboard.view', 'invoice.print'] as $k) {
            $this->assertFalse($byKey[$k]['sensitive'], $k);
        }
        $this->assertSame(['key', 'module', 'label_bn', 'label_en', 'sensitive'], array_keys($byKey['invoice.view']));
    }

    // 11
    public function test_forged_livewire_actions_are_rejected(): void
    {
        $edit = 'App\\Livewire\\Roles\\Edit';
        if (! class_exists($edit) || ! class_exists(Livewire::class)) {
            $this->markTestSkipped('App\\Livewire\\Roles\\Edit is built by the frontend agent; RoleService and route guards are covered above.');
        }
        $role = $this->service()->create('Target', ['invoice.view']);
        $this->actingAs($this->userWith('Sales'));
        Livewire::test($edit, ['role' => $role->id])->assertForbidden();
        $this->assertSame(['invoice.view'], $role->permissions()->pluck('key')->all());
    }

    private function expectValidation(callable $fn, string $field): void
    {
        try {
            $fn();
            $this->fail("no validation error for $field");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    private function screenKeys(): array
    {
        preg_match_all('/`([a-z_]+\.[a-z_]+)`/', file_get_contents(base_path('docs/screens.md')), $m);

        return array_values(array_unique($m[1]));
    }

    private function files(string $dir): array
    {
        $out = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if (preg_match('/\.(php|blade\.php)$/', $f->getFilename())) {
                $out[] = $f->getPathname();
            }
        }

        return $out;
    }
}
