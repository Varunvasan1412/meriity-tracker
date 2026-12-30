<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signed-in, active accounts only.
 *  · Ends the session after the idle limit, and after the absolute limit whatever happens.
 *  · Ends it when the account was switched off or its sessions were revoked (password or role change): the session
 *    carries the account's session_version and must still match it.
 *  · Client accounts are refused until the client portal is switched on, and when their company is switched off.
 *  · Accounts with a temporary password can only choose a new one or sign out.
 */
class SignedIn
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->toLogin($request, null);
        }
        $s = $request->session();
        $now = time();
        $why = match (true) {
            $user->refusal() !== null => $user->refusal(),
            (int) $s->get('auth.version') !== $user->session_version => 'You were signed out because your account changed. Please sign in again.',
            $now - (int) $s->get('auth.seen', 0) > config('teams.idle_minutes') * 60 => 'You were signed out after a period of inactivity.',
            $now - (int) $s->get('auth.at', 0) > config('teams.absolute_hours') * 3600 => 'Your session has ended. Please sign in again.',
            default => null,
        };
        if ($why) {
            Auth::logout();
            $s->invalidate();
            $s->regenerateToken();

            return $this->toLogin($request, $why);
        }
        if ($user->must_change_password && ! $request->routeIs('password.*', 'logout')) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Choose a new password first.'], 403)
                : redirect()->route('password.edit');
        }
        $s->put('auth.seen', $now);

        return $next($request);
    }

    private function toLogin(Request $request, ?string $message): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message ?? 'Please sign in.'], 401);
        }
        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('login')->with('info', $message);
    }
}
