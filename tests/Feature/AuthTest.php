<?php

namespace Tests\Feature;

use App\Domain\Auth\Identifier;
use App\Models\LoginLog;
use App\Models\User;
use App\Support\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use LogicException;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function login(string $identifier, string $password = 'password', array $extra = [])
    {
        return $this->from('/login')->post('/login', ['identifier' => $identifier, 'password' => $password] + $extra);
    }

    // 1
    public function test_login_by_email_and_phone_succeeds_and_logs(): void
    {
        $a = User::factory()->create(['email' => 'a@example.com']);
        $this->login('A@Example.com')->assertRedirect('/');
        $this->assertAuthenticatedAs($a);
        $this->assertNotNull($a->fresh()->last_login_at);
        $this->assertDatabaseHas('login_logs', ['user_id' => $a->id, 'success' => true, 'event' => 'login', 'identifier' => 'a@example.com', 'failure_reason' => null]);

        auth()->logout();
        $b = User::factory()->create(['email' => null, 'phone' => '01712345678']);
        $this->login('01712345678')->assertRedirect('/');
        $this->assertAuthenticatedAs($b);
    }

    public function test_login_view_for_guest_and_redirect_for_authenticated(): void
    {
        if (View::exists('auth.login')) {
            $this->get('/login')->assertOk();
        }
        $this->actingAs(User::factory()->create())->get('/login')->assertRedirect('/');
    }

    // 2
    public function test_failures_share_one_message_and_log_reasons(): void
    {
        $u = User::factory()->create(['email' => 'u@example.com']);
        $off = User::factory()->inactive()->create(['email' => 'off@example.com']);

        foreach ([['u@example.com', 'bad'], ['nobody@example.com', 'x'], ['off@example.com', 'password']] as [$id, $pw]) {
            $this->login($id, $pw)->assertRedirect('/login')
                ->assertSessionHasErrors(['identifier' => __('auth.failed')])
                ->assertSessionHasInput('identifier', $id);
        }
        $this->assertGuest();
        $this->assertDatabaseHas('login_logs', ['failure_reason' => 'wrong_password', 'user_id' => $u->id, 'success' => false]);
        $this->assertDatabaseHas('login_logs', ['failure_reason' => 'unknown_user', 'user_id' => null, 'identifier' => 'nobody@example.com']);
        $this->assertDatabaseHas('login_logs', ['failure_reason' => 'inactive', 'user_id' => $off->id]);
        $this->assertSame(3, LoginLog::count());
    }

    // 3
    public function test_sixth_attempt_is_locked_logged_and_recovers(): void
    {
        $u = User::factory()->create(['email' => 'u@example.com']);
        for ($i = 0; $i < 5; $i++) {
            $this->login('u@example.com', 'bad');
        }
        $this->login('u@example.com', 'password')->assertSessionHasErrors(['identifier' => __('auth.failed')]);
        $this->assertGuest();
        $this->assertDatabaseHas('login_logs', ['failure_reason' => 'locked', 'user_id' => $u->id]);
        $this->assertSame(1, LoginLog::where('failure_reason', 'locked')->count());

        // a different IP is not locked
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])->login('u@example.com')->assertRedirect('/');
        auth()->logout();

        $this->travel(16)->minutes();
        $this->login('u@example.com')->assertRedirect('/');
        $this->assertAuthenticatedAs($u);
    }

    // 4
    public function test_phone_normalisation_and_login_variants(): void
    {
        foreach (['01712345678', '+8801712345678', '8801712345678', '০১৭১২৩৪৫৬৭৮', '+880 1712-345678'] as $raw) {
            $this->assertSame('01712345678', Identifier::phone($raw), $raw);
            $this->assertSame('01712345678', Identifier::normalise($raw));
        }
        $this->assertNull(Identifier::phone('12345'));
        $this->assertSame('a@b.com', Identifier::normalise(' A@B.com '));

        $this->assertSame('01712345678', User::factory()->create(['email' => null, 'phone' => '+8801712345678'])->phone);
        foreach (['01712345678', '+8801712345678', '০১৭১২৩৪৫৬৭৮'] as $raw) {
            $this->login($raw)->assertRedirect('/');
            auth()->logout();
        }
        $this->assertSame(3, LoginLog::where('success', true)->where('identifier', '01712345678')->count());
    }

    // 5
    public function test_logout_ends_session_blocks_cache_and_logs_event(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->get('/session/ping')->assertHeader('Cache-Control', 'no-store, private');
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertDatabaseHas('login_logs', ['user_id' => $u->id, 'event' => 'logout', 'success' => true]);
        $this->get('/session/ping')->assertRedirect('/login');
    }

    // 6
    public function test_expired_session_redirects_page_and_401_for_xhr(): void
    {
        $this->assertSame(120, config('session.lifetime'));
        $this->get('/account')->assertRedirect('/login');
        $this->getJson('/account')->assertUnauthorized();
        $this->withHeader('X-Livewire', 'true')->put('/account/preferences')->assertStatus(401);
    }

    public function test_ping_returns_204_for_user_and_401_for_xhr_guest(): void
    {
        $this->actingAs(User::factory()->create())->get('/session/ping')->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->getJson('/session/ping')->assertUnauthorized();
    }

    // 7
    public function test_password_change(): void
    {
        $u = User::factory()->create(['email' => 'u@example.com']);
        $oldHash = $u->password;
        $this->mock(AuditService::class)->shouldReceive('record')->once()
            ->withArgs(fn ($action, $subject, $b, $a, $r) => $action === 'user.password_changed' && $subject->is($u) && $b === [] && $a === [] && $r === null);

        $this->actingAs($u)->from('/account')->put('/account/password', [
            'current_password' => 'password', 'password' => 'newpass99', 'password_confirmation' => 'newpass99',
        ])->assertRedirect('/account')->assertSessionHas('status', 'password-updated');

        $this->assertTrue(Hash::check('newpass99', $u->fresh()->password));
        $this->assertDatabaseHas('login_logs', ['user_id' => $u->id, 'event' => 'password_changed', 'success' => true]);

        // another device still holding the old password hash is signed out
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($u->fresh())->withSession(['password_hash_web' => $oldHash])->get('/session/ping')->assertRedirect('/login');
    }

    public function test_password_change_validation(): void
    {
        $u = User::factory()->create();
        $put = fn (array $d) => $this->actingAs($u)->from('/account')->put('/account/password', $d);

        $put(['current_password' => 'wrong', 'password' => 'newpass99', 'password_confirmation' => 'newpass99'])->assertSessionHasErrors('current_password');
        $put(['current_password' => 'password', 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $put(['current_password' => 'password', 'password' => 'newpass99', 'password_confirmation' => 'other'])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('password', $u->fresh()->password));
        $this->assertDatabaseMissing('login_logs', ['event' => 'password_changed']);
    }

    // 8
    public function test_preferences_saved_and_applied_on_next_login(): void
    {
        $u = User::factory()->create(['email' => 'u@example.com']);
        $this->actingAs($u)->from('/account')->put('/account/preferences', ['language' => 'en', 'density' => 'compact'])
            ->assertRedirect('/account')->assertSessionHas('status', 'preferences-updated');
        $this->assertSame(['en', 'compact'], [$u->fresh()->language, $u->fresh()->density]);

        $this->post('/logout');
        $this->login('u@example.com')->assertRedirect('/');
        $this->get('/session/ping');
        $this->assertSame('en', app()->getLocale());

        $this->from('/account')->put('/account/preferences', ['language' => 'fr', 'density' => 'compact'])->assertSessionHasErrors('language');
    }

    public function test_locale_switch_updates_logged_in_user_and_user_language_beats_cookie(): void
    {
        $u = User::factory()->create(['language' => 'bn']);
        $this->actingAs($u)->post('/locale', ['locale' => 'en']);
        $this->assertSame('en', $u->fresh()->language);
        $this->withUnencryptedCookie('locale', 'bn')->get('/session/ping');
        $this->assertSame('en', app()->getLocale());
    }

    // 9
    public function test_guest_redirected_and_returns_to_intended_url(): void
    {
        $u = User::factory()->create(['email' => 'u@example.com']);
        foreach (['/', '/account', '/session/ping'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->post('/logout')->assertRedirect('/login');
        $this->put('/account/password')->assertRedirect('/login');

        $this->get('/account');
        $this->post('/login', ['identifier' => 'u@example.com', 'password' => 'password'])->assertRedirect(url('/account'));
        $this->assertAuthenticatedAs($u);
        $this->getJson('/health')->assertOk(); // public stays public
    }

    // 10
    public function test_login_logs_cannot_be_edited_or_deleted(): void
    {
        foreach (Route::getRoutes() as $route) {
            $this->assertStringNotContainsString('login-log', $route->uri());
            $this->assertStringNotContainsString('login_log', $route->uri());
        }

        $log = LoginLog::create(['identifier' => 'x', 'success' => false, 'event' => 'login']);
        $this->assertNotNull($log->fresh()->created_at);
        $this->assertFalse($log->timestamps);

        try {
            $log->update(['identifier' => 'y']);
            $this->fail('update must be blocked');
        } catch (LogicException) {
        }
        try {
            $log->delete();
            $this->fail('delete must be blocked');
        } catch (LogicException) {
        }
        $this->assertSame('x', $log->fresh()->identifier);
    }

    // 11
    public function test_create_admin_command_and_force(): void
    {
        $this->artisan('app:create-admin')
            ->expectsQuestion('Name', 'Owner')->expectsQuestion('Email or phone', 'Owner@Example.com')
            ->expectsQuestion('Password (min 8)', 'secret123')->assertSuccessful();
        $admin = User::where('email', 'owner@example.com')->first();
        $this->assertTrue($admin->is_super_admin);
        $this->assertTrue(Hash::check('secret123', $admin->password));

        $this->artisan('app:create-admin')->assertFailed();
        $this->assertSame(1, User::count());

        $this->artisan('app:create-admin', ['--force' => true])
            ->expectsQuestion('Name', 'Second')->expectsQuestion('Email or phone', '+8801712345678')
            ->expectsQuestion('Password (min 8)', 'secret123')->assertSuccessful();
        $this->assertSame('01712345678', User::where('name', 'Second')->value('phone'));
    }

    public function test_create_admin_rejects_short_password(): void
    {
        $this->artisan('app:create-admin')
            ->expectsQuestion('Name', 'Owner')->expectsQuestion('Email or phone', 'o@example.com')
            ->expectsQuestion('Password (min 8)', 'short')->assertFailed();
        $this->assertSame(0, User::count());
    }

    // 12
    public function test_passwords_are_never_stored_in_logs_or_audit(): void
    {
        $this->mock(AuditService::class)->shouldReceive('record')->once()
            ->withArgs(fn (...$args) => ! str_contains(json_encode($args), 'newpass99'));
        $u = User::factory()->create(['email' => 'u@example.com']);

        $this->login('u@example.com', 'wrongpw123');
        $this->actingAs($u)->put('/account/password', ['current_password' => 'password', 'password' => 'newpass99', 'password_confirmation' => 'newpass99']);

        $dump = json_encode(LoginLog::all()->toArray());
        foreach (['wrongpw123', 'newpass99'] as $secret) {
            $this->assertStringNotContainsString($secret, $dump);
        }
    }
}
