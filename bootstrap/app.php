<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        $middleware->web(append: [\App\Http\Middleware\EnsureAccountActive::class]);
        $middleware->alias(['super_admin' => \App\Http\Middleware\EnsureSuperAdmin::class]);

        $middleware->validateCsrfTokens(except: [
            'api/*',
            'shop/share-target',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (\Throwable $e) {
            \App\Services\SystemCrashLogger::logException($e);
        });
    })->create();
