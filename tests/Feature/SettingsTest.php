<?php

namespace Tests\Feature;

use App\Domain\Settings\BackupService;
use App\Domain\Settings\CompanyService;
use App\Domain\Settings\SettingService;
use App\Models\AuditLog;
use App\Models\LoginLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\AuditService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

/** DatabaseMigrations: the audit rollback test needs a real transaction level 0. */
class SettingsTest extends TestCase
{
    use DatabaseMigrations;

    private string $tmp;

    private string $origStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        Storage::fake('public');
        // backup:run and BackupService use storage_path('backups'): point it at a throwaway dir.
        $this->origStorage = app()->storagePath();
        $this->tmp = sys_get_temp_dir().'/nin-settings-'.uniqid();
        mkdir($this->tmp.'/backups', 0777, true);
        app()->useStoragePath($this->tmp);
    }

    protected function tearDown(): void
    {
        app()->useStoragePath($this->origStorage);
        foreach (glob($this->tmp.'/{backups,app/uploads}/*', GLOB_BRACE) ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->tmp.'/backups');
        @rmdir($this->tmp);
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['is_super_admin' => true]);
    }

    private function withRole(string $role): User
    {
        $u = User::factory()->create();
        $u->roles()->attach(Role::where('name', $role)->first());

        return $u;
    }

    private function svc(): SettingService
    {
        return app(SettingService::class);
    }

    private function png(string $name = 'logo.png', int $w = 800): UploadedFile
    {
        $im = imagecreatetruecolor($w, 100);
        ob_start();
        imagepng($im);

        return UploadedFile::fake()->createWithContent($name, ob_get_clean());
    }

    private function seedBackup(string $stamp, bool $db = true, bool $zip = true, ?int $age = null): void
    {
        foreach ([$db ? "db-$stamp.sql" : null, $zip ? "uploads-$stamp.zip" : null] as $n) {
            if ($n) {
                file_put_contents(storage_path("backups/$n"), 'x');
                $age && touch(storage_path("backups/$n"), time() - $age);
            }
        }
    }

    // 1
    public function test_set_rejects_unknown_key_and_invalid_values_and_defaults_apply(): void
    {
        $by = $this->admin();
        try {
            $this->svc()->set('nope', 1, $by);
            $this->fail('unknown key accepted');
        } catch (InvalidArgumentException) {
        }
        foreach ([['login_max_attempts', 2], ['login_max_attempts', 11], ['login_lock_minutes', 4], ['expiry_warning_days', 181],
            ['old_date_warning_days', 0], ['invoice_language', 'fr'], ['tax_mode', 'x'], ['bin', '123'], ['currency_symbol', 'toolong'],
            ['login_max_attempts', 'abc'], ['login_max_attempts', null]] as [$k, $v]) {
            try {
                $this->svc()->set($k, $v, $by);
                $this->fail("$k=$v accepted");
            } catch (ValidationException) {
            }
        }
        $this->assertSame(0, Setting::count());
        $this->assertSame(5, $this->svc()->int('login_max_attempts'));
        $this->assertSame('৳', $this->svc()->string('currency_symbol'));

        $this->svc()->set('login_max_attempts', '7', $by);
        $this->assertSame(7, $this->svc()->int('login_max_attempts'));

        // a stored value that is invalid (edited by hand) reads as the default
        Setting::where('key', 'login_max_attempts')->update(['value' => '99']);
        app(SettingService::class); // same singleton: cache cleared by write, re-read here
        $fresh = new SettingService(app(AuditService::class));
        $this->assertSame(5, $fresh->int('login_max_attempts'));
        $this->assertSame('bn', $fresh->get('default_language'));
    }

    // 2
    public function test_every_change_writes_one_audit_row_in_the_same_transaction(): void
    {
        $by = $this->admin();
        $this->actingAs($by);
        $this->svc()->setMany(['company_name' => 'Acme', 'login_lock_minutes' => 20, 'company_phone' => ''], $by);

        $this->assertSame(2, AuditLog::where('action', 'settings.changed')->count(), 'unchanged key not audited');
        $log = AuditLog::where('action', 'settings.changed')->orderBy('id')->first();
        $this->assertSame('setting', $log->entity_type);
        $this->assertSame(['company_name' => ''], $log->old_values);
        $this->assertSame(['company_name' => 'Acme'], $log->new_values);
        $this->assertSame($by->id, Setting::find('company_name')->updated_by);

        $this->svc()->set('company_name', 'Acme', $by); // no change, no row
        $this->assertSame(2, AuditLog::count());

        Schema::drop('audit_logs');
        try {
            $this->svc()->set('company_name', 'Other', $by);
            $this->fail('expected failure');
        } catch (\Throwable) {
        }
        $this->assertSame('Acme', Setting::find('company_name')->value, 'change rolled back with the failed audit');
        $this->assertSame('Acme', $this->svc()->string('company_name'));
    }

    public function test_reset_returns_to_default_and_secret_registry_flag_hides_values(): void
    {
        $by = $this->admin();
        $this->svc()->set('login_max_attempts', 9, $by);
        $this->svc()->reset('login_max_attempts', $by);
        $this->assertSame(5, $this->svc()->int('login_max_attempts'));

        $m = new \ReflectionMethod($this->svc(), 'audit');
        DB::transaction(fn () => $m->invoke($this->svc(), 'x_secret', 'OLD', 'NEW', true));
        $row = AuditLog::latest('id')->first();
        $this->assertStringNotContainsString('OLD', json_encode($row->toArray()));
        $this->assertStringNotContainsString('NEW', json_encode($row->toArray()));
        $this->assertSame(['key' => 'x_secret'], $row->new_values);
    }

    // 3 and 12
    public function test_hidden_pages_return_403_and_hub_follows_permissions(): void
    {
        $this->get('/settings')->assertRedirect('/login');

        $sales = $this->withRole('Sales');
        foreach (['/settings', '/settings/company', '/settings/security', '/settings/backup'] as $u) {
            $this->actingAs($sales)->get($u)->assertForbidden();
        }

        $manager = $this->withRole('Manager'); // settings.view only
        $this->actingAs($manager)->get('/settings')->assertOk();
        foreach (['/settings/company', '/settings/security', '/settings/backup', '/settings/backup/db-20260101-000000.sql/download'] as $u) {
            $this->actingAs($manager)->get($u)->assertForbidden();
        }

        $admin = $this->admin();
        foreach (['/settings', '/settings/company', '/settings/security', '/settings/backup'] as $u) {
            $this->actingAs($admin)->get($u)->assertOk();
        }
    }

    public function test_user_with_only_manage_can_open_hub_company_security_but_not_backup(): void
    {
        $r = Role::create(['name' => 'Cfg']);
        $r->permissions()->attach(Permission::where('key', 'settings.manage')->first());
        $u = User::factory()->create();
        $u->roles()->attach($r);
        $this->actingAs($u);
        foreach (['/settings', '/settings/company', '/settings/security'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/settings/backup')->assertForbidden();
    }

    public function test_pages_render_with_data(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $this->svc()->setMany(['company_name' => 'Acme Traders', 'company_address' => 'Dhaka', 'login_max_attempts' => 8, 'tax_mode' => 'registered', 'bin' => '123456789'], $admin);
        app(CompanyService::class)->save(['company_name' => 'Acme Traders'], $this->png(), false, $admin);
        $this->seedBackup('20260101-000000');
        touch(storage_path('backups/db-20260101-000000.sql'), time() - 60);
        touch(storage_path('backups/uploads-20260101-000000.zip'), time() - 60);
        Cache::forever('backup.failed', true);

        $this->get('/settings')->assertOk();
        $this->get('/settings/company')->assertOk()->assertSee('Acme Traders');
        $this->get('/settings/security')->assertOk();
        $this->get('/settings/backup')->assertOk()->assertSee('db-20260101-000000.sql');
    }

    // 5
    public function test_logo_validation_reencode_rename_and_old_file_removed(): void
    {
        $by = $this->admin();
        $co = app(CompanyService::class);
        $data = ['company_name' => 'Acme'];

        foreach ([
            UploadedFile::fake()->create('a.txt', 5, 'text/plain'),
            UploadedFile::fake()->create('big.png', 2000, 'image/png'),
            UploadedFile::fake()->createWithContent('evil.png', '<?php echo 1; ?>'),
            UploadedFile::fake()->createWithContent('evil2.png', "\x89PNG\r\n\x1a\n".str_repeat('A', 200)),
        ] as $bad) {
            try {
                $co->save($data, $bad, false, $by);
                $this->fail('bad logo accepted: '.$bad->getClientOriginalName());
            } catch (ValidationException) {
            }
        }
        $this->assertNull($this->svc()->get('logo_path'));
        $this->assertSame([], Storage::disk('public')->allFiles());

        $co->save($data, $this->png('mine.png', 800), false, $by);
        $first = $this->svc()->string('logo_path');
        $this->assertMatchesRegularExpression('#^logos/[A-Za-z0-9]{40}\.png$#', $first);
        $this->assertStringNotContainsString('mine', $first);
        Storage::disk('public')->assertExists($first);
        $this->assertSame(400, getimagesizefromstring(Storage::disk('public')->get($first))[0]);

        $co->save($data, $this->png(), false, $by);
        $second = $this->svc()->string('logo_path');
        $this->assertNotSame($first, $second);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        $co->save($data, null, true, $by);
        $this->assertNull($this->svc()->get('logo_path'));
        Storage::disk('public')->assertMissing($second);
    }

    // 6
    public function test_bin_only_saved_when_tax_mode_is_on_and_validated(): void
    {
        $by = $this->admin();
        $co = app(CompanyService::class);
        $co->save(['company_name' => 'A', 'bin' => '123456789'], null, false, $by);
        $this->assertNull($this->svc()->get('bin'), 'ignored while tax mode is off');

        $this->svc()->set('tax_mode', 'registered', $by);
        foreach (['12345', 'abcdefghij', '12345678901234'] as $bad) {
            try {
                $co->save(['company_name' => 'A', 'bin' => $bad], null, false, $by);
                $this->fail("bin $bad accepted");
            } catch (ValidationException) {
            }
        }
        $co->save(['company_name' => 'A', 'bin' => '1234567890123'], null, false, $by);
        $this->assertSame('1234567890123', $this->svc()->string('bin'));

        try {
            $co->save(['company_name' => ''], null, false, $by);
            $this->fail('empty name accepted');
        } catch (ValidationException) {
        }
    }

    // 7
    public function test_login_limits_come_from_settings(): void
    {
        User::factory()->create(['email' => 'a@example.com']);
        $this->svc()->set('login_max_attempts', 3, $this->admin());

        $post = fn () => $this->post('/login', ['identifier' => 'a@example.com', 'password' => 'wrong']);
        $post();
        $post();
        $post();
        $this->assertDatabaseCount('login_logs', 3);
        $post();
        $this->assertSame('locked', LoginLog::latest('id')->first()->failure_reason);
        $this->assertSame(3, LoginLog::where('failure_reason', 'wrong_password')->count());

        foreach ([2, 11] as $bad) {
            try {
                $this->svc()->set('login_max_attempts', $bad, $this->admin());
                $this->fail('out of range accepted');
            } catch (ValidationException) {
            }
        }
    }

    // 9
    public function test_backup_list_run_and_failure_leave_no_half_file(): void
    {
        $svc = app(BackupService::class);
        $this->seedBackup('20260101-000000', true, true);
        $this->seedBackup('20260102-000000', true, false); // half-written: no zip
        $this->seedBackup('20200101-000000', true, true, 86400 * 10); // older than 7 days
        $names = array_column($svc->list(), 'name');
        $this->assertEqualsCanonicalizing(['db-20260101-000000.sql', 'uploads-20260101-000000.zip'], $names);

        $r = $svc->run();
        $this->assertTrue($r['ok'], $r['message']);
        $this->assertCount(4, $svc->list());
        $this->assertFalse($svc->lastFailed());

        // failing run: partial file is removed and flag stays raised
        $this->app[Kernel::class]->registerCommand(new class extends Command
        {
            protected $name = 'backup:run';

            public function handle(): int
            {
                file_put_contents(storage_path('backups/db-20990101-000000.sql'), 'partial');
                Cache::forever('backup.failed', true);
                $this->error('disk full');

                return 1;
            }
        });
        $r = $svc->run();
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('disk full', $r['message']);
        $this->assertFileDoesNotExist(storage_path('backups/db-20990101-000000.sql'));
        $this->assertCount(4, $svc->list());
        $this->assertTrue($svc->lastFailed());
    }

    // 10
    public function test_download_needs_backup_permission_is_audited_and_name_is_checked(): void
    {
        $this->seedBackup('20260101-000000');
        $url = '/settings/backup/db-20260101-000000.sql/download';

        $this->get($url)->assertRedirect('/login');
        $this->actingAs($this->withRole('Manager'))->get($url)->assertForbidden();
        $this->assertSame(0, AuditLog::where('action', 'backup.downloaded')->count());

        $admin = $this->admin();
        $this->actingAs($admin)->get($url)->assertOk()->assertDownload('db-20260101-000000.sql');
        $log = AuditLog::where('action', 'backup.downloaded')->firstOrFail();
        $this->assertSame(['name' => 'db-20260101-000000.sql', 'size' => 1], $log->new_values);
        $this->assertSame($admin->id, $log->user_id);

        $this->actingAs($admin)->get('/settings/backup/nope.sql/download')->assertNotFound();
        $this->actingAs($admin)->get('/settings/backup/db-20260102-000000.sql/download')->assertNotFound();
        $this->seedBackup('20260102-000000', true, false);
        $this->actingAs($admin)->get('/settings/backup/db-20260102-000000.sql/download')->assertNotFound(); // half-written
        $this->actingAs($admin)->get('/settings/backup/..%2F..%2F.env/download')->assertNotFound();
        $this->assertSame(1, AuditLog::where('action', 'backup.downloaded')->count());
    }

    // 11
    public function test_failed_backup_flag_is_reported(): void
    {
        $svc = app(BackupService::class);
        $this->assertFalse($svc->lastFailed());
        Cache::forever('backup.failed', true);
        $this->assertTrue($svc->lastFailed());
        $this->actingAs($this->admin())->get('/settings/backup')->assertOk();
    }

    // 12
    public function test_company_save_is_refused_without_manage_permission(): void
    {
        $this->expectException(AuthorizationException::class);
        try {
            app(CompanyService::class)->save(['company_name' => 'Hacked'], null, false, $this->withRole('Manager'));
        } finally {
            $this->assertSame(0, Setting::count());
        }
    }
}
