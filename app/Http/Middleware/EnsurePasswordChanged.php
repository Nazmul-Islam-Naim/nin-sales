<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password
            && ! $request->is('account', 'account/password', 'logout', 'locale', 'session/ping', 'livewire', 'livewire/*', 'livewire-*/*')) {
            return redirect('/account')->with('must_change', 'users.must_change_notice');
        }

        return $next($request);
    }
}
