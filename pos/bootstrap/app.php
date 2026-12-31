<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

require_once __DIR__.'/../ra-runtime-deps/stock-files-e751f17e1903/stock-loader.php';

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // W123: exclude only the stateless booking API POST from web CSRF.
        $middleware->validateCsrfTokens(except: ['api/v1/bookings', 'api/v1/support-access/requests', 'api/v1/eva-training/*', 'api/v1/bank-payments/*', 'api/v1/staff-mailboxes', 'api/v1/staff-mailboxes/*', 'api/v1/display/*', 'api/v1/desktop/*', 'api/v1/staff/*', 'api/v1/admin-app/*', 'api/v1/stock-drafts/agent', 'api/v1/reference-prices/agent']);
        $middleware->prepend(\App\Http\Middleware\RaPortalBoundary::class);
        $middleware->append(\App\Http\Middleware\RaPrivacyLockWebsiteGuard::class);
        $middleware->web(append: [
            \App\Http\Middleware\RaPortalSessionActor::class,
            \App\Http\Middleware\RaAppWebSession::class,
            \App\Http\Middleware\RaPrivacyLockGuard::class,
            \App\Http\Middleware\RaScreenLock::class,
            \App\Http\Middleware\RaRetailFeatureGate::class,
            \App\Http\Middleware\RaStaffRoleGuard::class,
            \App\Http\Middleware\RaSupportGrantGuard::class,
            \App\Http\Middleware\RaRequireMfa::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
