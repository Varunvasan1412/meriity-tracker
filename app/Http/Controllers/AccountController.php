<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use App\Support\Alerts;
use App\Support\Totp;
use App\Support\WhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/** Your own name, password, two-step sign-in and sessions. */
class AccountController extends Controller
{
    public function show(Request $request)
    {
        $secret = $request->session()->get('2fa.pending');

        return view('account', [
            'secret' => $secret ? trim(chunk_split($secret, 4, ' ')) : null,
            'uri' => $secret ? Totp::uri($secret, $this->me()->email) : null,
            'mailOn' => Alerts::mailIsOn(),
            'whatsAppOn' => WhatsApp::isOn(),
            'layout' => $this->me()->isClient() ? 'layouts.portal' : 'layouts.app',
            'codes' => $request->session()->get('recovery_codes'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->me()->update($request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'job_title' => ['nullable', 'string', 'max:120'],
        ]));

        return back()->with('ok', 'Saved.');
    }

    /** How this person wants to hear about things. */
    public function alerts(Request $request): RedirectResponse
    {
        $request->merge(['phone' => preg_replace('/[\s().-]/', '', $request->string('phone')->toString())]);
        $d = $request->validate(['phone' => ['nullable', 'regex:/^\+[1-9]\d{7,14}$/', 'required_if_accepted:whatsapp_alerts']], [
            'phone.regex' => 'Write the number with its country code, for example +91 98765 43210.', 'phone.required_if_accepted' => 'Add the number to send WhatsApp messages to.',
        ]);
        $this->me()->update(['phone' => $d['phone'] ?? null, 'email_alerts' => $request->boolean('email_alerts'), 'whatsapp_alerts' => $request->boolean('whatsapp_alerts')]);

        return back()->with('ok', 'Saved.');
    }

    public function editPassword()
    {
        return view('auth.password');
    }

    /** Signs out every other session. */
    public function password(Request $request): RedirectResponse
    {
        $me = $this->me();
        $this->checkPassword($request, 'current');
        $d = $request->validate(['password' => ['required', 'string', 'max:72', 'confirmed', 'different:current', AuthController::passwordRule()]], [
            'password.different' => 'Choose a password that is different from the current one.',
        ]);
        $me->forceFill(['password' => $d['password'], 'must_change_password' => false]);
        $this->endOtherSessions($request, $me);
        Audit::log('password changed', $me->email);

        return redirect()->route('home')->with('ok', 'Your password is changed. Any other sessions were signed out.');
    }

    public function revoke(Request $request): RedirectResponse
    {
        $this->checkPassword($request);
        $this->endOtherSessions($request, $this->me());
        Audit::log('other sessions signed out', $this->me()->email);

        return back()->with('ok', 'Every other session has been signed out.');
    }

    public function twoFactorStart(Request $request): RedirectResponse
    {
        $this->checkPassword($request);
        $request->session()->put('2fa.pending', Totp::newSecret());

        return redirect()->to(route('account').'#two-step');
    }

    public function twoFactorConfirm(Request $request): RedirectResponse
    {
        $me = $this->me();
        $secret = $request->session()->get('2fa.pending');
        $step = $secret ? Totp::verify($secret, $request->string('code')->toString()) : null;
        if ($step === null) {
            return redirect()->to(route('account').'#two-step')->withErrors(['code' => "That code didn't match. Check the time on your phone and try the newest code."]);
        }
        $codes = Totp::recoveryCodes();
        $me->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => array_map(fn ($c) => Hash::make($c), $codes),
            'two_factor_enabled_at' => now(),
            'two_factor_last_step' => $step,
        ])->save();
        $request->session()->forget('2fa.pending');
        Audit::log('two-step sign-in on', $me->email);

        return redirect()->to(route('account').'#two-step')->with('recovery_codes', $codes);
    }

    public function twoFactorDisable(Request $request): RedirectResponse
    {
        $this->checkPassword($request);
        $this->me()->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_enabled_at' => null, 'two_factor_last_step' => null])->save();
        $request->session()->forget('2fa.pending');
        Audit::log('two-step sign-in off', $this->me()->email);

        return redirect()->to(route('account').'#two-step')->with('ok', 'Two-step sign-in is off.');
    }

    private function checkPassword(Request $request, string $field = 'password'): void
    {
        if (! Hash::check($request->string($field)->toString(), $this->me()->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages([$field => 'That is not your current password.']);
        }
    }

    private function endOtherSessions(Request $request, User $me): void
    {
        $me->session_version++;
        $me->save();
        $request->session()->regenerate();
        $request->session()->put('auth.version', $me->session_version); // keep this one
    }
}
