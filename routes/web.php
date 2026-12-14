<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\LoginController;
use App\Http\Middleware\NoStore;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class);
Route::post('/locale', [LocaleController::class, 'update']);

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::middleware(['auth', NoStore::class])->group(function () {
    Route::view('/', 'dashboard');
    Route::post('/logout', [LoginController::class, 'destroy']);
    Route::get('/account', [AccountController::class, 'show']);
    Route::put('/account/password', [AccountController::class, 'password']);
    Route::put('/account/preferences', [AccountController::class, 'preferences']);
    Route::get('/session/ping', [AccountController::class, 'ping']);

    Route::middleware('can:role.manage')->group(function () {
        Route::view('/roles', 'roles.index');
        Route::view('/roles/create', 'roles.edit', ['role' => null]);
        // Plain id (not model binding) so authorization runs before the 404 lookup.
        Route::get('/roles/{role}', fn (string $role) => view('roles.edit', ['role' => Role::findOrFail($role)->id]))->whereNumber('role');
    });

    Route::middleware('can:user.manage')->group(function () {
        Route::view('/users', 'users.index');
        Route::view('/users/create', 'users.form', ['user' => null]);
        Route::get('/users/{user}/edit', fn (string $user) => view('users.form', ['user' => User::findOrFail($user)->id]))->whereNumber('user');
    });

    // Read-only: GET pages only, never a write route (spec 005).
    Route::middleware('can:audit.view')->group(function () {
        Route::view('/audit-log', 'audit.index');
        Route::view('/audit-log/logins', 'audit.logins');
    });

    if (app()->environment('local')) {
        Route::view('/dev/components', 'dev.components');
    }
});
