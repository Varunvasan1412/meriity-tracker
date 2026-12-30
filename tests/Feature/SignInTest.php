<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Totp;
use ReflectionMethod;
use Tests\TestCase;

class SignInTest extends TestCase
{
    private function login(User $u, string $password = self::PASSWORD)
    {
        return $this->post('/login', ['email' => $u->email, 'password' => $password]);
    }

    private function codeFor(string $secret, int $offset = 0): string
    {
        $decode = new ReflectionMethod(Totp::class, 'decode');
        $code = new ReflectionMethod(Totp::class, 'code');

        return $code->invoke(null, $decode->invoke(null, $secret), intdiv(time(), 30) + $offset);
    }

    public function test_setup_needs_the_key_and_works_once(): void
    {
        $this->get('/login')->assertRedirect('/setup');
        $d = ['name' => 'Owner', 'email' => 'Owner@Example.test', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];
        $this->post('/setup', $d + ['setup_key' => 'wrong'])->assertSessionHasErrors('setup_key');
        $this->post('/setup', ['password' => 'short', 'password_confirmation' => 'short'] + $d + ['setup_key' => 'test-key'])->assertSessionHasErrors('password');
        $this->post('/setup', $d + ['setup_key' => 'test-key'])->assertRedirect('/');
        $this->assertSame(['owner', 'owner@example.test'], [User::first()->role, User::first()->email]);
        $this->get('/overview')->assertOk();
        $this->post('/setup', $d + ['setup_key' => 'test-key'])->assertNotFound();
    }

    public function test_five_wrong_passwords_lock_the_account(): void
    {
        $u = $this->person();
        foreach (range(1, 5) as $i) {
            $this->login($u, 'nope')->assertSessionHas('error');
        }
        $this->login($u)->assertSessionHas('error');
        $this->assertGuest();
        $this->travel(16)->minutes();
        $this->login($u)->assertRedirect('/');
        $this->assertAuthenticatedAs($u);
    }

    public function test_a_temporary_password_must_be_changed_first(): void
    {
        $owner = $this->person('owner');
        $this->as($owner)->post('/team', ['name' => 'New Person', 'email' => 'new@example.test', 'role' => 'employee'])->assertSessionHas('temp_password');
        $temp = session('temp_password');
        $this->post('/logout');
        $this->login(User::firstWhere('email', 'new@example.test'), $temp)->assertRedirect('/');
        $this->get('/tasks')->assertRedirect('/password');
        $this->post('/password', ['current' => $temp, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertSessionHasNoErrors();
        $this->get('/my-day')->assertOk();
    }

    public function test_sessions_end_when_access_changes_or_time_runs_out(): void
    {
        $owner = $this->person('owner');
        $u = $this->person('manager');
        $this->login($u);
        $this->get('/projects')->assertOk();
        $u->refresh()->forceFill(['session_version' => $u->session_version + 1])->save();
        app('auth')->forgetGuards();
        $this->get('/projects')->assertRedirect('/login');

        $this->login($u);
        $this->travel(config('teams.idle_minutes') + 1)->minutes();
        app('auth')->forgetGuards();
        // time() is the real clock, so move the session's stamp back instead.
        $this->withSession(['auth.seen' => time() - config('teams.idle_minutes') * 60 - 1])->get('/projects')->assertRedirect('/login');

        $this->as($owner)->put("/team/{$u->id}", ['name' => $u->name, 'role' => 'manager', 'is_active' => 0]);
        $this->assertFalse($u->refresh()->is_active);
        $this->post('/logout');
        $this->login($u)->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_two_step_sign_in(): void
    {
        $u = $this->person();
        $this->as($u)->post('/account/two-step', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->as($u)->post('/account/two-step', ['password' => self::PASSWORD]);
        $secret = session('2fa.pending');
        $this->get('/account')->assertOk()->assertSee('data-qr', false);
        $this->post('/account/two-step/confirm', ['code' => $this->codeFor($secret, -1)])->assertSessionHas('recovery_codes');
        $codes = session('recovery_codes');
        $this->get('/account')->assertSee($codes[0]);
        $this->post('/logout');

        $this->login($u)->assertRedirect('/login/code');
        $this->assertGuest();
        $this->get('/tasks')->assertRedirect('/login');
        $this->post('/login/code', ['code' => '000000'])->assertSessionHasErrors('code');
        $good = $this->codeFor($secret);
        $this->post('/login/code', ['code' => $good]);
        $this->assertAuthenticatedAs($u);
        $this->post('/logout');
        $this->login($u);
        $this->post('/login/code', ['code' => $good])->assertSessionHasErrors('code'); // each code works once
        $this->post('/login/code', ['code' => strtolower($codes[1])]);
        $this->assertAuthenticatedAs($u);
        $this->post('/logout');
        $this->login($u);
        $this->post('/login/code', ['code' => $codes[1]])->assertSessionHasErrors('code'); // so does each recovery code
    }

    public function test_owner_accounts_are_protected(): void
    {
        $owner = $this->person('owner');
        $admin = $this->person('admin');
        $this->as($admin)->get("/team/{$owner->id}")->assertForbidden();
        $this->as($admin)->put("/team/{$owner->id}", ['name' => 'x x', 'role' => 'employee'])->assertForbidden();
        $this->as($admin)->post("/team/{$owner->id}/reset")->assertForbidden();
        $this->as($admin)->post('/team', ['name' => 'Bad', 'email' => 'b@example.test', 'role' => 'owner'])->assertSessionHasErrors('role');
        $this->as($admin)->post('/team', ['name' => 'Bad', 'email' => 'b@example.test', 'role' => 'client_admin'])->assertSessionHasErrors('role');
        $this->as($admin)->put("/team/{$admin->id}", ['name' => 'Admin', 'role' => 'owner'])->assertSessionHasErrors('role');
        $this->as($owner)->put("/team/{$owner->id}", ['name' => 'Owner', 'role' => 'employee'])->assertSessionHas('error');
        $this->assertSame('owner', $owner->refresh()->role);
    }

    public function test_visitors_get_the_landing_page_and_others_their_own(): void
    {
        $owner = $this->person('owner'); // before the first account, the sign-in page is the setup page
        $this->get('/')->assertOk()->assertSee('all in one app')->assertSee(route('login'));
        $this->get('/login')->assertOk()->assertSee(route('home'));
        $this->get('/projects')->assertRedirect('/login');
        $this->as($owner)->get('/')->assertRedirect('/overview');
        $this->as($this->person())->get('/')->assertRedirect('/my-day');
    }
}
