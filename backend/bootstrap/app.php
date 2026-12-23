<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\RequireAdminTwoFactor;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SpeakLearnersLanguage;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();                       // cookie sessions with CSRF for our own website
        $middleware->throttleApi();
        $middleware->appendToGroup('api', [EnsureAccountActive::class]);
        $middleware->append([SecurityHeaders::class, SpeakLearnersLanguage::class]);
        $middleware->alias(['can.do' => RequirePermission::class, 'admin.2fa' => RequireAdminTwoFactor::class]);
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
    })->create();
