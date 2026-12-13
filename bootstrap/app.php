<?php

use App\Http\Middleware\CheckRole;
use App\Http\Middleware\EnsureProTier;
use App\Http\Middleware\RecordClientAccessLog;
use App\Http\Middleware\ResolveWebTenantContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: [
            'webhooks/*',
        ]);

        $middleware->appendToGroup('web', [
            ResolveWebTenantContext::class,
        ]);

        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            ResolveWebTenantContext::class,
        );

        $middleware->alias([
            'role' => CheckRole::class,
            'pro' => EnsureProTier::class,
            'access-log' => RecordClientAccessLog::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
