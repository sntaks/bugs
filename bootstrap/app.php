<?php

use App\Http\Middleware\EnsureEmailVerified;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\RedirectIfUnverified;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: [
            '/result/*',
            '/timeout/*',
            '/b2c/balance/result/*',
            '/b2c/balance/timeout/*',
            '/c2b/balance/result/*',
            '/c2b/balance/timeout/*',
            '/b2c/status/result/*',
            '/b2c/status/timeout/*',
        ]);

        $middleware->alias([
            'redirect.authenticated' => RedirectIfAuthenticated::class,
            'verified' => EnsureEmailVerified::class,
            // 'redirect.unverified' => RedirectIfUnverified::class,
        ]);

        // Apply redirect.unverified globally to handle Fortify redirects
        $middleware->group('web', [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            ValidateCsrfToken::class,
            SubstituteBindings::class,
            RedirectIfUnverified::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
