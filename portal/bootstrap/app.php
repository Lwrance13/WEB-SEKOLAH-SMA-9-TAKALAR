<?php

use App\Support\DatabaseOutage;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(static fn (Request $request) => route(
            $request->routeIs('teacher.*') ? 'teacher.login' : 'admin.login'
        ));
        $middleware->redirectUsersTo(static fn (Request $request) => route(
            $request->routeIs('teacher.*') ? 'teacher.dashboard' : ($request->user()->adminHomeRoute()
                ?? ($request->user()->can('manage-attendance') ? 'teacher.dashboard' : 'public.home'))
        ));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(static function (Throwable $e, Request $request) {
            if (config('app.debug') || ! DatabaseOutage::matches($e)) {
                return null;
            }

            $headers = ['Retry-After' => '300'];

            return $request->expectsJson()
                ? response()->json(['message' => 'Layanan sedang dalam pemeliharaan. Coba lagi dalam beberapa menit.'], 503, $headers)
                : response()->view('errors.database', [], 503, $headers);
        });
    })
    ->create();