<?php

use App\Http\Middleware\EnsureDreamSelectionLocked;
use App\Http\Middleware\RedirectIfDreamSelectionLocked;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo(function () {
            $user = auth()->user();

            if ($user === null) {
                return '/login';
            }

            return route($user->homeRouteName());
        });

        $middleware->alias([
            'dreams.locked' => EnsureDreamSelectionLocked::class,
            'dreams.unlocked' => RedirectIfDreamSelectionLocked::class,
            'education.complete' => EnsureEducationProfileComplete::class,
            'education.incomplete' => RedirectIfEducationProfileComplete::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
