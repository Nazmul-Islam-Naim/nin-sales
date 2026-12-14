<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Usage: CanAny::class.':settings.view,settings.manage' passes when the user holds at least one. */
class CanAny
{
    public function handle(Request $request, Closure $next, string ...$abilities)
    {
        abort_unless(Gate::any($abilities), 403);

        return $next($request);
    }
}
