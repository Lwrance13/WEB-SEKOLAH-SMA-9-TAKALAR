<?php

use Illuminate\Foundation\Application;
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
            $request->routeIs('teacher.*') ? 'teacher.dashboard' : 'admin.publikasi.index'
        ));
    })
    ->withExceptions()
    ->create();