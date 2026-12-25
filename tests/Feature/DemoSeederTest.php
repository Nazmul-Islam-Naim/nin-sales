<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 22:00:00');
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        User::factory()->superAdmin()->create();
    }

    public function test_fills_every_active_menu_with_consistent_stock_and_a_second_run_changes_nothing(): void
    {
        $this->seed(DemoSeeder::class);

        $tables = ['products', 'retailers', 'suppliers', 'purchases', 'supplier_payments', 'invoices', 'payments', 'credit_notes', 'damages', 'stock_counts', 'account_transfers'];
        $counts = array_map(fn (string $table): int => DB::table($table)->count(), array_combine($tables, $tables));
        $this->assertNotContains(0, $counts);
        $this->assertTrue(Invoice::where('over_limit', true)->exists());
        $this->assertTrue(Invoice::where('status', 'void')->exists());
        $this->artisan('stock:verify')->assertSuccessful();

        $this->seed(DemoSeeder::class);

        $this->assertSame($counts, array_map(fn (string $table): int => DB::table($table)->count(), array_combine($tables, $tables)));
    }

    public function test_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        try {
            $this->app->make(DemoSeeder::class)->run();
            $this->fail('DemoSeeder ran in production.');
        } catch (RuntimeException $e) {
            $this->assertSame('DemoSeeder runs only in the local environment.', $e->getMessage());
        }
        $this->assertDatabaseEmpty('retailers');
    }
}
