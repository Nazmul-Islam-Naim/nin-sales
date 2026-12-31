<?php

namespace Tests\Feature;

use App\Http\Middleware\SetLocale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_ok(): void
    {
        $this->getJson('/health')->assertOk()->assertJson(['status' => 'ok', 'app' => true, 'db' => true, 'storage' => true])
            ->assertJsonStructure(['last_backup_at']);
    }

    public function test_locale_switch_sets_cookie_and_validates(): void
    {
        $this->from('/')->post('/locale', ['locale' => 'bn'])->assertRedirect('/')->assertCookie('locale');
        $this->postJson('/locale', ['locale' => 'fr'])->assertStatus(422)->assertJsonValidationErrors('locale');
    }

    public function test_cookie_sets_app_locale(): void
    {
        $req = Request::create('/', 'GET', [], ['locale' => 'bn']);
        (new SetLocale)->handle($req, fn () => response('ok'));
        $this->assertSame('bn', app()->getLocale());
    }

    public function test_dev_components_hidden_outside_local(): void
    {
        $this->actingAs(User::factory()->create())->get('/dev/components')->assertNotFound(); // env is testing
    }

    public function test_dashboard_when_view_exists(): void
    {
        if (! View::exists('dashboard')) {
            $this->markTestSkipped('dashboard view comes from frontend');
        }
        $this->actingAs(User::factory()->create())->get('/')->assertOk();
    }

    public function test_backup_run_creates_files_prunes_old(): void
    {
        // Throwaway storage path: this test must never touch (or delete) the real storage/backups.
        $orig = app()->storagePath();
        $tmp = sys_get_temp_dir().'/nin-backup-'.uniqid();
        File::ensureDirectoryExists($tmp.'/backups');
        app()->useStoragePath($tmp);

        try {
            File::ensureDirectoryExists($tmp.'/app/private/receipts/2026/12');
            File::put($tmp.'/app/private/receipts/2026/12/r.pdf', 'receipt');
            $dir = storage_path('backups');
            $old = "$dir/db-old-test.sql";
            touch($old, strtotime('-8 days'));

            $this->artisan('backup:run')->assertSuccessful();

            $this->assertFileDoesNotExist($old);
            $this->assertNotEmpty(glob("$dir/db-2*.sql"));
            $zip = new \ZipArchive;
            $zip->open(glob("$dir/uploads-*.zip")[0]);
            $this->assertNotFalse($zip->locateName('receipts/2026/12/r.pdf'));
            $zip->close();
            $this->assertNull(Cache::get('backup.failed'));
        } finally {
            app()->useStoragePath($orig);
            File::deleteDirectory($tmp);
        }
    }
}
