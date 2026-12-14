<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\LoginLog;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Regression: pages must render real rows (the view once called changes() on an accessor and returned 500). */
class AuditPagesWithRowsTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_and_login_pages_render_with_rows_and_filters(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $admin = User::factory()->create(['is_super_admin' => true]);
        $role = Role::first();
        AuditLog::create([
            'user_id' => $admin->id, 'action' => 'role.permissions_changed', 'entity_type' => 'role', 'entity_id' => $role->id,
            'old_values' => ['keys' => ['a']], 'new_values' => ['added' => ['b'], 'removed' => ['a']], 'reason' => 'because',
            'ip_address' => '127.0.0.1', 'created_at' => now(),
        ]);
        LoginLog::create(['user_id' => $admin->id, 'identifier' => 'x@example.test', 'success' => false, 'failure_reason' => 'wrong_password', 'event' => 'login', 'ip_address' => '127.0.0.1', 'created_at' => now()]);

        $this->actingAs($admin);
        foreach (['/audit-log', '/audit-log?action=role.*', '/audit-log?entity_type=role&q=because', '/audit-log/logins', '/audit-log/logins?result=failure&ip=127.0.0.1'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/audit-log')->assertSee('role.permissions_changed', false);
    }
}
