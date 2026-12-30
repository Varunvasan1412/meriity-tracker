<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Client sign-ins. Managers use it from a client's page; a client admin uses it in the portal for their own company.
 * org() is the check that keeps the two apart, so every method starts there.
 */
class ClientPeopleController extends Controller
{
    public function index()
    {
        return view('portal.people', ['org' => $this->org(), 'people' => $this->org()->users()->orderByDesc('is_active')->orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $org = $this->org();
        $request->merge(['email' => Str::lower(trim($request->string('email')->toString()))]);
        $d = $request->validateWithBag('person', [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users')],
            'role' => ['required', Rule::in(array_keys(User::clientRoles()))],
        ], ['email.unique' => 'That email already has an account.']);
        $password = User::temporaryPassword();
        $person = User::create([...$d, 'organization_id' => $org->id, 'password' => $password, 'must_change_password' => true, 'is_active' => true]);
        Audit::log('client account created', $person->email, ['client' => $org->name, 'role' => $person->role]);

        return $this->back()->with('temp_password', $password)->with('temp_for', $person->only('name', 'email'));
    }

    public function update(Request $request): RedirectResponse
    {
        $person = $this->person($request);
        $d = $request->validate(['role' => ['required', Rule::in(array_keys(User::clientRoles()))], 'is_active' => ['required', 'boolean']]);
        if ($person->id === $this->me()->id) {
            return $this->back()->with('error', "You can't change your own role or switch off your own account.");
        }
        $person->fill($d);
        if ($person->isDirty()) {
            $person->session_version++; // signs them out everywhere
            $person->save();
            Audit::log('client access changed', $person->email, ['role' => $person->role, 'active' => $person->is_active]);
        }

        return $this->back()->with('ok', "{$person->name} saved.");
    }

    public function reset(Request $request): RedirectResponse
    {
        $person = $this->person($request);
        if ($person->id === $this->me()->id) {
            return redirect()->route('account')->with('info', 'Change your own password here.');
        }
        $password = $person->resetAccess();
        Audit::log('password reset', $person->email);

        return $this->back()->with('temp_password', $password)->with('temp_for', $person->only('name', 'email'));
    }

    private function org(): Organization
    {
        $me = $this->me();
        if ($me->isClient()) {
            abort_unless($me->role === 'client_admin', 403, "Your role doesn't allow this.");

            return $me->organization;
        }

        return Organization::visibleTo($me)->findOrFail((int) request()->route('id'));
    }

    private function person(Request $request): User
    {
        return $this->org()->users()->whereIn('role', array_keys(User::clientRoles()))->findOrFail((int) $request->route('person'));
    }

    private function back(): RedirectResponse
    {
        return $this->me()->isClient() ? redirect()->route('portal.people') : redirect()->to(route('clients.show', $this->org()->id).'#people');
    }
}
