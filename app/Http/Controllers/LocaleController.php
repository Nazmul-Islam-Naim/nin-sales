<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

class LocaleController extends Controller
{
    public function update(Request $request)
    {
        $data = $request->validate(['locale' => ['required', 'in:bn,en']]);
        // Logged-in user's saved language wins in SetLocale, so the switch must update it too.
        $request->user()?->update(['language' => $data['locale']]);

        return back()->withCookie(Cookie::make('locale', $data['locale'], 60 * 24 * 365));
    }
}
