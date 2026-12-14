<?php

use App\Http\Middleware\AuthenticateJwt;
use App\Http\Middleware\ClearingServiceAuth;
use App\Http\Middleware\CorrelationId;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\RequireScope;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['middleware' => ['web', 'auth']])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(CorrelationId::class);
        $middleware->alias([
            'jwt' => AuthenticateJwt::class,
            'scope' => RequireScope::class,
            'role' => EnsureRole::class,
            'clearing.auth' => ClearingServiceAuth::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
