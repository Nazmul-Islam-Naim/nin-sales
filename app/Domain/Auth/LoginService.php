<?php

namespace App\Domain\Auth;

use App\Domain\Settings\SettingService;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

class LoginService
{
    public function attempt(Request $request, string $rawIdentifier, string $password, bool $remember): bool
    {
        $identifier = Identifier::normalise($rawIdentifier);
        $key = 'login:'.sha1($identifier.'|'.$request->ip());
        $user = User::where('email', $identifier)->orWhere('phone', $identifier)->first();

        $reason = match (true) {
            RateLimiter::tooManyAttempts($key, $this->limit('login_max_attempts', 'max_attempts')) => 'locked',
            $user === null => 'unknown_user',
            ! $user->is_active => 'inactive',
            ! Hash::check($password, $user->password) => 'wrong_password',
            default => null,
        };

        if ($reason !== null) {
            // ponytail: lock window runs from the first failure (RateLimiter decay), not the last
            if ($reason !== 'locked') {
                RateLimiter::hit($key, $this->limit('login_lock_minutes', 'lock_minutes') * 60);
            }
            $this->log($request, $identifier, $user, false, $reason);

            return false;
        }

        RateLimiter::clear($key);
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        $this->log($request, $identifier, $user, true);

        return true;
    }

    /** Editable limit from Settings (spec 025); config/auth_login.php is the fallback if settings cannot be read. */
    private function limit(string $setting, string $configKey): int
    {
        try {
            return app(SettingService::class)->int($setting);
        } catch (Throwable) {
            return (int) config("auth_login.$configKey");
        }
    }

    public function logout(Request $request): void
    {
        $user = $request->user();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if ($user) {
            $this->log($request, $user->email ?? $user->phone, $user, true, null, 'logout');
        }
    }

    /** Never throws: a logging failure must not block the user. Never receives passwords. */
    public function log(Request $request, string $identifier, ?User $user, bool $success, ?string $reason = null, string $event = 'login'): void
    {
        try {
            LoginLog::create([
                'user_id' => $user?->id,
                'identifier' => Str::limit($identifier, 150, ''),
                'success' => $success,
                'failure_reason' => $reason,
                'event' => $event,
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
