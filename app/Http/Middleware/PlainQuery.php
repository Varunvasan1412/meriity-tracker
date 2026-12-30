<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** No page here takes lists or broken text in its address. An altered link like ?status[]=x is read as if that part weren't there. */
class PlainQuery
{
    public function handle(Request $request, Closure $next)
    {
        $request->query->replace(array_filter($request->query->all(), fn ($v) => is_string($v) && mb_check_encoding($v, 'UTF-8')));

        return $next($request);
    }
}
