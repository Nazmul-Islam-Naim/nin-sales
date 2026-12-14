<?php

use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\SetLocale;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SetLocale::class, EnsurePasswordChanged::class]);
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/');
        $middleware->authenticateSessions(); // makes logoutOtherDevices effective
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Livewire updates count as XHR so an expired session answers 401, not a redirect.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson() || $request->hasHeader('X-Livewire'),
        );
        // 403 page: plain view, no exception text. JSON requests keep the default {message} body.
        $exceptions->render(function (AuthorizationException|HttpExceptionInterface $e, Request $request) {
            $status = $e instanceof AuthorizationException ? 403 : $e->getStatusCode();
            if ($status === 403 && ! $request->expectsJson() && ! $request->hasHeader('X-Livewire') && View::exists('errors.403')) {
                return response()->view('errors.403', [], 403);
            }
        });
    })->create();
