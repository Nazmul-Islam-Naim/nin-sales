<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\LoginController;
use App\Http\Middleware\CanAny;
use App\Http\Middleware\NoStore;
use App\Livewire\Products;
use App\Livewire\Retailers;
use App\Livewire\Settings;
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

    // Hub: settings.view or settings.manage; each child page has its own permission (Livewire actions re-check).
    Route::get('/settings', Settings\Hub::class)->name('settings.index')->middleware(CanAny::class.':settings.view,settings.manage');
    Route::middleware('can:settings.manage')->group(function () {
        Route::get('/settings/company', Settings\Company::class)->name('settings.company');
        Route::get('/settings/security', Settings\Security::class)->name('settings.security');
    });
    Route::middleware('can:settings.backup')->group(function () {
        Route::get('/settings/backup', Settings\Backup::class)->name('settings.backup');
        Route::get('/settings/backup/{name}/download', [BackupController::class, 'download'])->name('settings.backup.download');
    });

    // Fixed paths first so /products/{product} never swallows them. Livewire actions re-check permissions.
    Route::middleware('can:product.view')->get('/products', Products\Index::class)->name('products.index');
    Route::middleware('can:product.update')->group(function () {
        Route::get('/products/create', Products\Form::class)->name('products.create');
        Route::get('/products/categories', Products\Taxonomy::class)->name('products.categories');
        Route::get('/products/brands', Products\Taxonomy::class)->name('products.brands');
        Route::get('/products/{product}/edit', Products\Form::class)->name('products.edit')->whereNumber('product');
    });
    Route::get('/products/{product}', Products\Show::class)->name('products.show')->middleware('can:product.view')->whereNumber('product');

    // /retailers/create before {retailer}. Livewire actions re-check permissions.
    Route::middleware('can:retailer.view')->get('/retailers', Retailers\Index::class)->name('retailers.index');
    Route::middleware('can:retailer.update')->group(function () {
        Route::get('/retailers/create', Retailers\Form::class)->name('retailers.create');
        Route::get('/retailers/{retailer}/edit', Retailers\Form::class)->name('retailers.edit')->whereNumber('retailer');
    });
    Route::get('/retailers/{retailer}', Retailers\Show::class)->name('retailers.show')->middleware('can:retailer.view')->whereNumber('retailer');

    if (app()->environment('local')) {
        Route::view('/dev/components', 'dev.components');
    }
});
