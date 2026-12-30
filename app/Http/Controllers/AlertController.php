<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use Illuminate\Http\RedirectResponse;

class AlertController extends Controller
{
    public function index()
    {
        $me = $this->me();

        return view('alerts.index', ['me' => $me, 'alerts' => Alert::where('user_id', $me->id)->orderByDesc('id')->paginate(40), 'layout' => $me->isClient() ? 'layouts.portal' : 'layouts.app']);
    }

    /** Opening an alert marks it read and goes to what it is about. */
    public function open(int $id): RedirectResponse
    {
        $alert = Alert::where('user_id', $this->me()->id)->findOrFail($id);
        $alert->read_at ?? $alert->forceFill(['read_at' => now()])->save();

        return redirect('/'.ltrim($alert->path, '/'));
    }

    public function read(): RedirectResponse
    {
        Alert::where('user_id', $this->me()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }
}
