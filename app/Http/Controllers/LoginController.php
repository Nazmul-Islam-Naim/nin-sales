<?php

namespace App\Http\Controllers;

use App\Domain\Auth\LoginService;
use App\Http\Requests\LoginRequest;
use Illuminate\Http\Request;

class LoginController extends Controller
{
    public function create()
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request, LoginService $login)
    {
        if (! $login->attempt($request, $request->string('identifier'), $request->string('password'), $request->boolean('remember'))) {
            return back()->withInput($request->only('identifier'))
                ->withErrors(['identifier' => __('auth.failed')]);
        }

        return redirect()->intended('/');
    }

    public function destroy(Request $request, LoginService $login)
    {
        $login->logout($request);

        return redirect('/login');
    }
}
