<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Route guard for abilities in config/teams.php: ->middleware('role:admin'). */
class Can
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        abort_unless($request->user()?->allows($ability), 403, "Your role doesn't allow this.");

        return $next($request);
    }
}
