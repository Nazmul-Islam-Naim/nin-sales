<?php

namespace App\Http\Controllers;

use App\Domain\Auth\LoginService;
use App\Http\Requests\PasswordRequest;
use App\Http\Requests\PreferencesRequest;
use App\Support\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AccountController extends Controller
{
    public function show(Request $request)
    {
        return view('account', ['user' => $request->user()]);
    }

    public function password(PasswordRequest $request, LoginService $login, AuditService $audit)
    {
        $user = $request->user();
        $new = $request->string('password')->toString();

        $user->forceFill(['password' => $new, 'must_change_password' => false])->save();
        Auth::logoutOtherDevices($new);
        $login->log($request, $user->email ?? $user->phone, $user, true, null, 'password_changed');
        $audit->record('user.password_changed', $user, [], [], null);

        return back()->with('status', 'password-updated');
    }

    public function preferences(PreferencesRequest $request)
    {
        $request->user()->update($request->validated());

        return back()->with('status', 'preferences-updated');
    }

    public function ping()
    {
        return response()->noContent();
    }
}
