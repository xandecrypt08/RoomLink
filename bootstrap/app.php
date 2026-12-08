<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAdminUsesComputer;
use App\Http\Middleware\EnsureRecordIsInAdminsCollege;
use App\Http\Middleware\FacultyMiddleware;
use App\Http\Middleware\StudentMiddleware;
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
        $middleware->alias([
            'admin' => AdminMiddleware::class,
            'college' => EnsureRecordIsInAdminsCollege::class,
            'faculty' => FacultyMiddleware::class,
            'student' => StudentMiddleware::class,
        ]);

        // Cloudflare Tunnel runs on this computer and passes visitors on: trust
        // its "the visitor used HTTPS" headers, from this computer only, so
        // links and forms use the public https:// address.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);

        $middleware->web(append: [
            EnsureAccountIsActive::class,
            EnsureAdminUsesComputer::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));

        $middleware->redirectUsersTo(
            fn (Request $request) => route($request->user()->dashboardRoute() ?? 'login')
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
