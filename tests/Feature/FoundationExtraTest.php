<?php

namespace Tests\Feature;

use App\Domain\Settings\SettingService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class FoundationExtraTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_503_when_db_fails(): void
    {
        DB::shouldReceive('select')->andThrow(new \RuntimeException('down'));

        $this->getJson('/health')->assertStatus(503)
            ->assertJson(['status' => 'fail', 'app' => true, 'db' => false, 'storage' => true]);
    }

    public function test_dev_components_renders_markers_when_local(): void
    {
        $this->app['env'] = 'local';
        require base_path('routes/web.php'); // routes are env-gated at boot; re-register as local
        Route::getRoutes()->refreshNameLookups();

        $this->actingAs(User::factory()->create())->get('/dev/components')->assertOk()
            ->assertSee('Button')->assertSee('Badge (icon + text)')->assertSee('Empty state')
            ->assertSee('Modal title', false)->assertSee('Skeleton');
    }

    public function test_locale_invalid_or_missing_is_422(): void
    {
        $this->postJson('/locale', ['locale' => 'xx'])->assertStatus(422)->assertJsonValidationErrors('locale');
        $this->postJson('/locale', [])->assertStatus(422)->assertJsonValidationErrors('locale');
    }

    public function test_backup_failure_sets_flag(): void
    {
        $dir = storage_path('backups');
        File::ensureDirectoryExists($dir);
        $before = glob("$dir/*") ?: [];
        // force failure: DB table listing explodes inside phpDump
        DB::shouldReceive('connection')->andThrow(new \RuntimeException('boom'));

        $this->artisan('backup:run')->assertFailed();

        $this->assertTrue(Cache::get('backup.failed'));
        File::delete(array_diff(glob("$dir/*") ?: [], $before));
    }

    public function test_shell_has_sidebar_and_locale_forms_with_csrf(): void
    {
        $admin = User::factory()->superAdmin()->create();
        app(SettingService::class)->set('credit_limit_mode', 'approval', $admin); // the approvals item is shown only under this rule
        $html = $this->actingAs($admin)->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('<aside', $html);
        $this->assertStringContainsString('aria-label=', $html);
        foreach (config('navigation.items') as $item) {
            $this->assertStringContainsString('data-permission="'.($item['permission'] ?? '').'"', $html);
        }
        $this->assertSame(2, preg_match_all('#<form method="POST" action="[^"]*/locale">\s*<input type="hidden" name="_token"#', $html));
        $this->assertStringContainsString('name="locale" value="bn"', $html);
        $this->assertStringContainsString('name="locale" value="en"', $html);
    }

    public function test_nav_items_all_have_permission_key(): void
    {
        foreach (config('navigation.items') as $item) {
            $this->assertArrayHasKey('permission', $item, "nav item {$item['key']} lacks permission key");
            $this->assertArrayHasKey($item['group'], config('navigation.groups'));
        }
    }

    public function test_bn_en_lang_files_have_identical_keys(): void
    {
        foreach (glob(base_path('lang/en/*.php')) as $en) {
            $bn = base_path('lang/bn/'.basename($en));
            $this->assertFileExists($bn);
            $this->assertSame(
                array_keys(Arr::dot(require $en)),
                array_keys(Arr::dot(require $bn)),
                basename($en).' keys differ',
            );
        }
        $this->assertSame(count(glob(base_path('lang/en/*.php'))), count(glob(base_path('lang/bn/*.php'))));
    }
}
