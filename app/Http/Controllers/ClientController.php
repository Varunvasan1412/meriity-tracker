<?php

namespace App\Http\Controllers;

use App\Models\Approval;
use App\Models\ClientUpdate;
use App\Models\Organization;
use App\Models\Project;
use App\Support\Alerts;
use App\Support\Audit;
use App\Support\Standing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClientController extends Controller
{
    public function index()
    {
        $me = $this->me();

        return view('clients.index', ['clients' => Organization::visibleTo($me)
            ->withCount(['projects as open_projects' => fn ($q) => $q->visibleTo($me)->open(), 'issues as open_issues' => fn ($q) => $q->visibleTo($me)->open()])
            ->orderByDesc('is_active')->orderBy('name')->get()]);
    }

    public function show(int $id)
    {
        $me = $this->me();
        $client = Organization::visibleTo($me)->findOrFail($id);

        $projects = $client->projects()->visibleTo($me)->withCounts()->with('organization', 'manager')->orderBy('name')->get();

        return view('clients.show', [
            'client' => $client,
            'projects' => $projects,
            'standing' => Standing::of($me, $client, $projects),
            'people' => $me->allows('manage') ? $client->users()->orderByDesc('is_active')->orderBy('name')->get() : collect(),
            'updates' => ClientUpdate::visibleTo($me)->where('organization_id', $client->id)->with('user', 'project')->latest('id')->limit(6)->get(),
            'approvals' => Approval::visibleTo($me)->open()->where('organization_id', $client->id)->with('task')->oldest('id')->get(),
            'issues' => $client->issues()->visibleTo($me)->open()->with('organization', 'project', 'owner')->orderBy('severity')->orderByDesc('id')->limit(50)->get(),
        ]);
    }

    public function create()
    {
        return view('clients.form', ['client' => new Organization(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $client = Organization::create($this->validated($request));
        Audit::log('client added', $client->name);

        return redirect()->route('clients.show', $client)->with('ok', 'Client added.');
    }

    public function edit(int $id)
    {
        return view('clients.form', ['client' => Organization::visibleTo($this->me())->findOrFail($id)]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $client = Organization::visibleTo($this->me())->findOrFail($id);
        $client->update($this->validated($request, $client));
        Audit::log('client updated', $client->name);

        return redirect()->route('clients.show', $client)->with('ok', 'Client saved.');
    }

    /** Short news for the client. They see it in the portal and are told. */
    public function tell(Request $request, int $id): RedirectResponse
    {
        $me = $this->me();
        $client = Organization::visibleTo($me)->findOrFail($id);
        $d = $request->validateWithBag('update', ['body' => ['required', 'string', 'max:3000'], 'project_id' => ['nullable', 'integer']], ['body.required' => 'Write something first.']);
        $project = empty($d['project_id']) ? null : Project::visibleTo($me)->where('organization_id', $client->id)->whereNotIn('status', ['planning', 'archived'])->findOrFail($d['project_id']);
        ClientUpdate::create(['organization_id' => $client->id, 'project_id' => $project?->id, 'user_id' => $me->id, 'body' => $d['body']]);
        $people = $client->users()->active()->get();
        if (config('teams.client_portal')) {
            Alerts::add($people, 'update', 'News from Meriity'.($project ? " about {$project->name}" : ''), $d['body'], $project ? "portal/projects/{$project->id}" : 'portal');
        }

        return redirect()->to(route('clients.show', $id).'#updates')->with('ok', $people->isEmpty() ? 'Posted. Nobody at this client has a sign-in yet, so nobody was told.' : 'Posted, and they have been told.');
    }

    public function untell(int $id, int $update): RedirectResponse
    {
        $client = Organization::visibleTo($this->me())->findOrFail($id);
        ClientUpdate::visibleTo($this->me())->where('organization_id', $client->id)->findOrFail($update)->delete();

        return redirect()->to(route('clients.show', $id).'#updates')->with('ok', 'Removed.');
    }

    private function validated(Request $request, ?Organization $client = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160', Rule::unique('organizations')->ignore($client?->id)],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_email' => ['nullable', 'email:rfc', 'max:190'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'website' => [...$this->webAddress($request, 'website'), 'max:300'],
            'notes' => ['nullable', 'string', 'max:10000'],
        ], ['name.unique' => 'That client is already here.']) + ['is_active' => $request->boolean('is_active'), 'is_key' => $request->boolean('is_key')];
    }
}
