<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Employee accounts. Only owners can touch owners. Nobody changes their own role or switches themselves off, and
 * there is always at least one active owner. People are switched off, never deleted, so their history stays.
 */
class TeamController extends Controller
{
    public function index()
    {
        return view('team.index', ['people' => User::staff()->withCount('projects')->orderByDesc('is_active')->orderBy('name')->get()]);
    }

    public function create()
    {
        return view('team.form', ['person' => new User(['role' => 'employee', 'is_active' => true, 'weekly_hours' => 40]), 'roles' => $this->roles()]);
    }

    /** Creates the account and shows a temporary password once. They choose their own at first sign-in. */
    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => Str::lower(trim($request->string('email')->toString()))]);
        $d = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users')],
            'job_title' => ['nullable', 'string', 'max:120'],
            'role' => ['required', Rule::in(array_keys($this->roles()))],
            'weekly_hours' => ['sometimes', 'required', 'numeric', 'min:0', 'max:80'],
        ], ['email.unique' => 'That email already has an account.']);
        $password = User::temporaryPassword();
        $person = User::create([...$d, 'password' => $password, 'must_change_password' => true, 'is_active' => true]);
        Audit::log('account created', $person->email, ['role' => $person->role]);

        return redirect()->route('team.edit', $person)->with('temp_password', $password);
    }

    public function edit(int $id)
    {
        $person = User::staff()->findOrFail($id);
        $this->checkOwner($person);

        return view('team.form', ['person' => $person, 'roles' => $this->roles(), 'has' => $person->openTasks()->count()]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'role' => ['sometimes', Rule::in(array_keys($this->roles()))],
            'is_active' => ['sometimes', 'boolean'],
            'weekly_hours' => ['sometimes', 'required', 'numeric', 'min:0', 'max:80'],
        ]);

        return DB::transaction(function () use ($d, $id) {
            $owners = User::where('role', 'owner')->where('is_active', true)->lockForUpdate()->pluck('id');
            $person = User::staff()->findOrFail($id);
            $this->checkOwner($person);
            $person->fill($d);
            if ($person->isDirty(['role', 'is_active'])) {
                if ($person->id === $this->me()->id) {
                    return back()->with('error', "You can't change your own role or switch off your own account.");
                }
                if ($owners->contains($person->id) && $owners->count() === 1) {
                    return back()->with('error', 'There must always be at least one active owner.');
                }
                $person->session_version++; // signs them out everywhere
                Audit::log('access changed', $person->email, ['role' => $person->role, 'active' => $person->is_active]);
            }
            $left = $person->isDirty('is_active') && ! $person->is_active ? $person->openTasks()->count() : 0;
            $person->save();
            if ($left) {
                return redirect()->route('team.index')->with('ok', "{$person->name} is switched off. $left open ".Str::plural('task', $left).' now '.($left === 1 ? 'needs' : 'need').' someone else.')
                    ->with('ok_link', route('tasks.index', ['assignee' => $person->id]))->with('ok_text', $left === 1 ? 'See it' : 'See them');
            }

            return redirect()->route('team.index')->with('ok', "{$person->name} saved.");
        });
    }

    /** For a forgotten password or lost phone: new temporary password, two-step off, signed out everywhere. */
    public function reset(int $id): RedirectResponse
    {
        $person = User::staff()->findOrFail($id);
        $this->checkOwner($person);
        if ($person->id === $this->me()->id) {
            return redirect()->route('account')->with('info', 'Change your own password here.');
        }
        $password = $person->resetAccess();
        Audit::log('password reset', $person->email);

        return redirect()->route('team.edit', $person)->with('temp_password', $password);
    }

    private function checkOwner(User $person): void
    {
        abort_if($person->role === 'owner' && ! $this->me()->allows('owners'), 403, 'Only an owner can change an owner.');
    }

    private function roles(): array
    {
        return $this->me()->allows('owners') ? User::staffRoles() : array_diff_key(User::staffRoles(), ['owner' => 1]);
    }
}
