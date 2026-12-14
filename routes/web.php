<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'dashboard');
Route::get('/health', HealthController::class);
Route::post('/locale', [LocaleController::class, 'update']);

if (app()->environment('local')) {
    Route::view('/dev/components', 'dev.components');
}
