<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RememberActivity;
use App\Http\Middleware\SetLocale;
use App\Http\ProblemDetails;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Spatie\Permission\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        // Hors du groupe « web » : ni session, ni cookie.
        then: fn () => Route::middleware([SubstituteBindings::class, SetLocale::class])->group(__DIR__.'/../routes/exam-links.php'),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'locale']);

        $middleware->web(append: [
            SetLocale::class,
            RememberActivity::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->api(append: [SetLocale::class]);
        $middleware->throttleApi();
        $middleware->alias(['role' => RoleMiddleware::class, 'abilities' => CheckAbilities::class]);

        // La banque appelle ce point d'entrée sans session : c'est la signature HMAC qui l'authentifie.
        $middleware->preventRequestForgery(except: ['webhooks/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->expectsJson() || $request->is('api/v1/*'));
        $exceptions->render(fn (Throwable $error, Request $request) => $request->is('api/v1/*') ? ProblemDetails::from($error) : null);
    })->create();
