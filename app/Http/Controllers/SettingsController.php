<?php

namespace App\Http\Controllers;

use App\Mail\Notice;
use App\Support\Ai;
use App\Support\Alerts;
use App\Support\Audit;
use App\Support\State;
use App\Support\WhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** What is switched on, and whether the scheduled job is running. The values themselves live in .env, never on screen. */
class SettingsController extends Controller
{
    public function show()
    {
        $ran = State::at('tick');

        return view('settings', [
            'ran' => $ran,
            'late' => ! $ran || $ran->lt(now()->subMinutes(20)),
            'failed' => State::get('tick') === 'failed' ? State::get('tick.error') : null,
            'mail' => Alerts::mailIsOn(),
            'from' => config('mail.from.address'),
            'ai' => Ai::isOn(),
            'whatsapp' => WhatsApp::isOn(),
            'portal' => config('teams.client_portal'),
            'briefing' => sprintf('%02d:00, %s', config('teams.briefing_hour'), $this->days(config('teams.briefing_days'))),
            'zone' => config('teams.timezone'),
            'cron' => PHP_BINDIR.'/php '.base_path('artisan').' teams:tick',
        ]);
    }

    /** [1, 2, 3, 4, 5, 6] becomes "Mon to Sat". */
    private function days(array $days): string
    {
        $names = array_map(fn ($d) => date('D', strtotime("Sunday +$d days")), $days);

        return count($days) > 2 && end($days) - $days[0] === count($days) - 1 ? $names[0].' to '.end($names) : implode(', ', $names);
    }

    public function testMail(): RedirectResponse
    {
        if (! Alerts::mailIsOn()) {
            return back()->with('error', 'Email isn\'t set up yet, so there is nothing to test.');
        }
        try {
            Mail::to($this->me()->email)->send(new Notice('Email is working', 'Hello,', [['title' => 'This is the test you asked for from Meriity Teams.']]));
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'The mail server refused it: '.mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 200));
        }
        Audit::log('test email sent', $this->me()->email);

        return back()->with('ok', 'Sent to '.$this->me()->email.'. Check your junk folder if it isn\'t there in a minute.');
    }
}
