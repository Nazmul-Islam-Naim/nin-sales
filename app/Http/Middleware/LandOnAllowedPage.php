<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/** Home page for users without dashboard.view: the first menu page they may open, or a plain message. Never a 403. */
class LandOnAllowedPage
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Gate::allows('dashboard.view')) {
            return $next($request);
        }
        foreach (config('navigation.items') as $item) {
            if ($item['permission'] !== null && str_starts_with($item['url'], '/') && $item['url'] !== '/' && Gate::allows($item['permission'])) {
                return redirect($item['url']);
            }
        }

        return response()->view('no-access');
    }
}
