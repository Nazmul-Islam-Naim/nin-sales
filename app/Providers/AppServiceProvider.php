<?php

namespace App\Providers;

use App\Support\Permissions;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // docs/deploy.md: behind a proxy set TRUSTED_PROXIES so the real client IP is logged and throttled
        $proxies = config('auth_login.trusted_proxies');
        if ($proxies) {
            TrustProxies::at($proxies === '*' ? '*' : explode(',', $proxies));
        }

        // Every `module.action` ability is a permission gate. Super Admin passes all, unseeded keys are denied.
        // ponytail: resolved lazily instead of looping the permissions table, so boot never touches the DB.
        Gate::before(function ($user, string $ability) {
            if (! preg_match('/^[a-z_]+\.[a-z_]+$/', $ability)) {
                return null;
            }

            return $user->is_super_admin ? true : Permissions::allows($user, $ability);
        });
    }
}
