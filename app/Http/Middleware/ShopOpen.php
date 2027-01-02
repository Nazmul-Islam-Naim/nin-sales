<?php

namespace App\Http\Middleware;

use App\Domain\Settings\SettingService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;

// spec: 029-public-catalog-website
/** While the website is off it does not exist for visitors; whoever manages settings can look at it first. */
class ShopOpen
{
    public function __construct(private SettingService $settings) {}

    public function handle(Request $request, Closure $next)
    {
        $open = $this->settings->bool('website_enabled');
        abort_unless($open || $request->user()?->can('settings.manage'), 404);
        $request->attributes->set('shop_preview', ! $open);
        View::share('shopPreview', ! $open);

        return $next($request);
    }
}
