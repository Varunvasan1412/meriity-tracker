<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/** First-time setup, sign-in (with the optional second step) and sign-out. */
class AuthController extends Controller
{
    /** The same rule as the Meriity admin panel: 12+ characters, mixed, and not in a known data breach. */
    public static function passwordRule(): Password
    {
        return Password::min(12)->letters()->mixedCase()->numbers()->symbols()->uncompromised();
    }

    public function show()
    {
        if (Auth::check()) {
            return redirect()->route('home');
        }

        return User::query()->exists() ? view('auth.login') : redirect()->route('setup');
    }

    public function login(Request $request): RedirectResponse
    {
        $email = Str::lower(trim($request->string('email')->toString()));
        $lock = 'login-lock:'.sha1($email);
        $max = config('teams.lockout_attempts');
        $back = fn (string $m) => redirect()->route('login')->withInput(['email' => $email])->with('error', $m);

        if (RateLimiter::tooManyAttempts($lock, $max)) {
            $mins = max(1, (int) ceil(RateLimiter::availableIn($lock) / 60));

            return $back("Too many wrong attempts. Try again in $mins ".Str::plural('minute', $mins).'.');
        }
        if (! Auth::validate(['email' => $email, 'password' => $request->string('password')->toString()])) {
            RateLimiter::hit($lock, config('teams.lockout_minutes') * 60);
            Audit::log('sign-in failed', $email);

            return $back('That email and password do not match.');
        }
        $user = User::where('email', $email)->firstOrFail();
        if ($why = $user->refusal()) {
            Audit::log('sign-in refused', $email, ['why' => $why], $user);

            return $back($why);
        }
        RateLimiter::clear($lock);

        if ($user->hasTwoFactor()) {
            $request->session()->regenerate();
            $request->session()->put('login.pending', ['id' => $user->id, 'at' => time(), 'version' => $user->session_version]);

            return redirect()->route('login.code');
        }

        return $this->enter($request, $user);
    }

    public function showCode(Request $request)
    {
        return $request->session()->has('login.pending') ? view('auth.code') : redirect()->route('login');
    }

    /** The 6-digit code, or a recovery code, within 5 minutes of the password. */
    public function code(Request $request): RedirectResponse
    {
        $pending = $request->session()->get('login.pending');
        $user = $pending && time() - $pending['at'] <= 300 ? User::find($pending['id']) : null;
        if (! $user || ! $user->is_active || ! $user->hasTwoFactor() || $user->session_version !== $pending['version']) {
            $request->session()->forget('login.pending');

            return redirect()->route('login')->with('error', 'That took too long. Please sign in again.');
        }
        $lock = 'code-lock:'.$user->id;
        if (RateLimiter::tooManyAttempts($lock, config('teams.lockout_attempts'))) {
            $request->session()->forget('login.pending');

            return redirect()->route('login')->with('error', 'Too many wrong codes. Wait 15 minutes and sign in again.');
        }
        if (! $this->secondFactor($user, $request->string('code')->toString())) {
            RateLimiter::hit($lock, config('teams.lockout_minutes') * 60);
            Audit::log('two-step code failed', $user->email, [], $user);

            return back()->withErrors(['code' => "That code didn't work. Check the time on your phone, or use a recovery code."]);
        }
        RateLimiter::clear($lock);
        $request->session()->forget('login.pending');

        return $this->enter($request, $user);
    }

    public function logout(Request $request): RedirectResponse
    {
        Audit::log('signed out');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('info', 'You are signed out.');
    }

    /* ---------- first-time setup ---------- */

    public function showSetup()
    {
        return User::query()->exists() ? redirect()->route('login') : view('auth.setup', ['open' => filled(config('teams.setup_key'))]);
    }

    /** Creates the first owner. Needs TEAMS_SETUP_KEY, and only works while there are no accounts. */
    public function setup(Request $request): RedirectResponse
    {
        abort_if(User::query()->exists(), 404);
        $key = (string) config('teams.setup_key');
        if ($key === '' || ! hash_equals($key, $request->string('setup_key')->trim()->toString())) {
            Audit::log('setup key wrong');

            return back()->withInput($request->only('name', 'email'))->withErrors(['setup_key' => 'That setup key is not right. The installer printed it, and it is TEAMS_SETUP_KEY in .env.']);
        }
        $request->merge(['email' => Str::lower(trim($request->string('email')->toString()))]);
        $d = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'password' => ['required', 'string', 'max:72', 'confirmed', self::passwordRule()],
        ]);
        $user = User::create([...$d, 'role' => 'owner']);
        Audit::log('first owner created', $user->email, [], $user);

        return $this->enter($request, $user->refresh());
    }

    /* ---------- helpers ---------- */

    private function enter(Request $request, User $user): RedirectResponse
    {
        $to = $request->session()->pull('url.intended', route('home'));
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(['auth.at' => time(), 'auth.seen' => time(), 'auth.version' => $user->session_version]);
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();
        Audit::log('signed in', $user->email, ['two_step' => $user->hasTwoFactor()]);

        return redirect()->to($to);
    }

    private function secondFactor(User $user, string $code): bool
    {
        $digits = preg_replace('/\s/', '', $code);
        if (preg_match('/^\d{6}$/', $digits)) {
            $step = Totp::verify((string) $user->two_factor_secret, $digits, $user->two_factor_last_step);
            if ($step === null) {
                return false;
            }
            $user->forceFill(['two_factor_last_step' => $step])->save(); // each code works once

            return true;
        }
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
        if (strlen($code) !== 8) {
            return false;
        }
        $code = substr($code, 0, 4).'-'.substr($code, 4);
        $left = $user->two_factor_recovery_codes ?? [];
        foreach ($left as $i => $hash) {
            if (Hash::check($code, $hash)) {
                unset($left[$i]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($left)])->save();
                Audit::log('recovery code used', $user->email, ['left' => count($left)], $user);

                return true;
            }
        }

        return false;
    }
}
