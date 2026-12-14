<?php

namespace App\Http\Controllers;

use App\Domain\Auth\LoginService;
use App\Http\Requests\PasswordRequest;
use App\Http\Requests\PreferencesRequest;
use App\Support\AuditAction;
use App\Support\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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

        DB::transaction(function () use ($user, $new, $request, $login, $audit) {
            $user->forceFill(['password' => $new, 'must_change_password' => false])->save();
            Auth::logoutOtherDevices($new);
            $login->log($request, $user->email ?? $user->phone, $user, true, null, 'password_changed');
            $audit->record(AuditAction::USER_PASSWORD_CHANGED, $user, [], [], null);
        });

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
