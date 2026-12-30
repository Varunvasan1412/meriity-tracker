<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Keeps the two halves apart: 'side:staff' for the team's pages, 'side:client' for the portal. */
class Side
{
    public function handle(Request $request, Closure $next, string $side): Response
    {
        if ($request->user()->isClient() === ($side === 'client')) {
            return $next($request);
        }
        abort_if(! $request->isMethod('GET') || $request->expectsJson() || $side === 'client', 404);

        return redirect()->route('portal.home'); // a client following a link to a staff page
    }
}
