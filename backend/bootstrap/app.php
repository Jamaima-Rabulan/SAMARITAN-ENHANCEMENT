<?php

use App\Exceptions\Handler;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        // Unversioned API routes (/api/health). Feature routes are versioned below.
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Version 1 of the API: /api/v1/...
            Route::middleware('api')->prefix('api/v1')->group(base_path('routes/api_v1.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'ability' => \App\Http\Middleware\RequireAbility::class,
            'role' => \App\Http\Middleware\RequireRole::class,
        ]);
        $middleware->prependToGroup('api', \App\Http\Middleware\ForceJson::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Every /api/* request answers errors as JSON, in the one standard format.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*'));
        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*')) {
                return (new Handler)->handle($e);
            }
        });
    })->create();
