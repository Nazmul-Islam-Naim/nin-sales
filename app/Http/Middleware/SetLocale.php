<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        $locale = $request->user()?->language ?? $request->cookie('locale');
        if (in_array($locale, ['bn', 'en'], true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
