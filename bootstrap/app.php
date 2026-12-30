<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        // Hostinger sits behind a proxy: trust it for the visitor's IP (rate limits) and HTTPS (secure cookies).
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        $middleware->encryptCookies(except: ['theme']); // set by the page itself; holds only "light" or "dark"
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\PlainQuery::class);
        $middleware->alias([
            'signed-in' => \App\Http\Middleware\SignedIn::class,
            'side' => \App\Http\Middleware\Side::class,
            'role' => \App\Http\Middleware\Can::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A page left open past the session: go back to it with a message instead of a "419" page.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() === 419 && ! $request->expectsJson()) {
                return redirect()->back(fallback: '/')->withInput($request->except('password', 'password_confirmation', 'current', '_token'))
                    ->with('error', 'That page had been open too long. Please try again.');
            }

            return null;
        });
        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            return $request->expectsJson() ? null : redirect()->back(fallback: '/')->with('error', 'That file is too large. The limit is '.config('teams.upload_max_mb').' MB.');
        });
    })->create();
