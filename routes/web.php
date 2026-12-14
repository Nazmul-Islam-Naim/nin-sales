<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\LoginController;
use App\Http\Middleware\NoStore;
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

    if (app()->environment('local')) {
        Route::view('/dev/components', 'dev.components');
    }
});
