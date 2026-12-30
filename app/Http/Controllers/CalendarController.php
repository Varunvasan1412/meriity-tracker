<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use App\Support\Calendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** Calendar programs can't sign in, so the long random part of the address is what opens it. A new one replaces it. */
class CalendarController extends Controller
{
    public function feed(string $key): Response
    {
        $user = User::active()->where('calendar_key', $key)->first();
        abort_if(! $user || ($user->isClient() && (! config('teams.client_portal') || ! $user->organization?->is_active)), 404);

        return response(Calendar::for($user), 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'inline; filename="meriity-teams.ics"']);
    }

    public function create(): RedirectResponse
    {
        $me = $this->me();
        $me->forceFill(['calendar_key' => Str::random(48)])->save();
        Audit::log('calendar address created', $me->email);

        return redirect()->to(route('account').'#calendar')->with('ok', 'Your calendar address is ready. Any older one has stopped working.');
    }

    public function destroy(): RedirectResponse
    {
        $this->me()->forceFill(['calendar_key' => null])->save();

        return redirect()->to(route('account').'#calendar')->with('ok', 'The calendar address no longer works.');
    }
}
