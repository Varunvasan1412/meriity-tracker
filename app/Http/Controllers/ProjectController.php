<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Models\WorkEvent;
use App\Models\WorkGroup;
use App\Rules\Day;
use App\Support\Audit;
use App\Support\Phases;
use App\Support\Recurring;
use App\Support\TaskService;
use App\Support\Timeline;
use App\Support\WorkList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectController extends Controller
{
    public function index(Request $request)
    {
        $me = $this->me();
        $status = $request->query('status', 'open');
        $type = $request->query('type');
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        // The clients this person may see, and their own company's projects when there are any.
        $clients = Organization::visibleTo($me)->whereHas('projects', fn ($q) => $q->visibleTo($me))->orderBy('name')->pluck('name', 'id')->all()
            + (Project::visibleTo($me)->whereNull('organization_id')->exists() ? ['internal' => 'Internal'] : []);
        $client = $request->query('client');
        $client = is_string($client) && isset($clients[$client]) ? $client : null;
        $projects = Project::visibleTo($me)->withCounts()->with('organization', 'manager')
            ->when($status === 'open', fn ($q) => $q->open())
            ->when(array_key_exists($status, config('teams.project_statuses')), fn ($q) => $q->where('status', $status))
            ->when(array_key_exists((string) $type, config('teams.project_types')), fn ($q) => $q->where('type', $type))
            ->inService($this->service())
            ->when($client, fn ($q) => $client === 'internal' ? $q->whereNull('organization_id') : $q->where('organization_id', $client))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhereHas('organization', fn ($o) => $o->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))))
            ->orderBy('name')->paginate(30)->withQueryString();

        return view('projects.index', compact('projects', 'status', 'type', 'search', 'clients', 'client'));
    }

    public function create()
    {
        return view('projects.form', ['project' => new Project(['manager_id' => $this->me()->id, 'organization_id' => request()->integer('client') ?: null])] + $this->lists());
    }

    public function store(Request $request, WorkList $list): RedirectResponse
    {
        $d = $this->validated($request);
        $project = DB::transaction(function () use ($request, $d, $list) {
            $project = Project::create([...$d, 'status' => 'onboarding', 'created_by' => $this->me()->id]);
            $this->syncMembers($project, $request);
            Phases::addChecks($project, Phases::groupsOf($project));
            $list->add($project, (array) $request->input('templates', []), $this->me());

            return $project;
        });
        Audit::log('project created', $project->name);

        return redirect()->route('projects.show', ['id' => $project->id, 'tab' => 'checklist'])->with('ok', 'Project created. It starts in Onboarding.');
    }

    public function show(Request $request, int $id)
    {
        $project = Project::visibleTo($this->me())->withCounts()->with('organization', 'manager', 'members')->findOrFail($id);
        $tab = in_array($request->query('tab'), ['checklist', 'list', 'timeline', 'recurring', 'issues', 'activity'], true) ? $request->query('tab') : 'board';
        $service = in_array($this->service(), $project->services, true) ? $this->service() : null;
        $checks = $project->checks()->with('doneBy')->get()->groupBy('phase');
        $data = ['project' => $project, 'tab' => $tab, 'service' => $service, 'checks' => $checks, 'repeats' => $project->recurring()->count(), 'waiting' => $project->recurring()->where('waiting', true)->count()];

        if ($tab === 'checklist') {
            $data['openTasks'] = $project->tasks()->open()->count();
        } elseif ($tab === 'recurring') {
            $data['rules'] = $project->recurring()->with('assignee')->get();
            $data['people'] = $this->people();
        } elseif ($tab === 'timeline') {
            $data['rows'] = Timeline::rows($project->tasks()->visibleTo($this->me())->inService($service)->with('assignee')->whereNotNull('due_date')->orderBy('due_date')->limit(60)->get());
            $data['undated'] = $project->tasks()->visibleTo($this->me())->inService($service)->open()->whereNull('due_date')->count();
        } elseif ($tab === 'issues') {
            $data['issues'] = $project->issues()->with('organization', 'project', 'owner')->orderByRaw("CASE WHEN status IN ('resolved','declined') THEN 1 ELSE 0 END")->orderBy('severity')->orderByDesc('id')->paginate(30)->withQueryString();
        } elseif ($tab === 'activity') {
            $data['events'] = WorkEvent::where('project_id', $project->id)->with('user', 'task', 'issue')->orderByDesc('id')->paginate(50)->withQueryString();
        } else {
            $open = $project->tasks()->visibleTo($this->me())->inService($service)->open()->with('assignee')->withCount('comments', 'attachments')->orderBy('position')->orderBy('id')->get();
            $done = $project->tasks()->visibleTo($this->me())->inService($service)->where('status', 'completed')->with('assignee')->withCount('comments', 'attachments')->latest('completed_at')->limit($tab === 'board' ? 15 : 100)->get();
            $open->each->setRelation('project', $project);
            $done->each->setRelation('project', $project);
            $data['doneCount'] = $service ? $project->tasks()->visibleTo($this->me())->inService($service)->where('status', 'completed')->count() : $project->done_count;
            $data['columns'] = collect(config('teams.task_statuses'))->map(fn ($l, $k) => $k === 'completed' ? $done : $open->where('status', $k)->values());
        }

        return view('projects.show', $data);
    }

    public function edit(int $id)
    {
        return view('projects.form', ['project' => $this->project($id)->load('members')] + $this->lists($this->project($id)));
    }

    public function update(Request $request, int $id, TaskService $tasks, WorkList $list, Recurring $recurring): RedirectResponse
    {
        $project = $this->project($id);
        $d = $this->validated($request, $project);
        [$moved, $added] = DB::transaction(function () use ($request, $project, $d, $tasks, $list) {
            [$before, $type] = [Phases::groupsOf($project), $project->type];
            $project->update($d);
            $this->syncMembers($project, $request);
            // Work for a group that was taken off goes to the main one, so no task is left without a group.
            $project->recurring()->whereNotIn('service', $project->services)->update(['service' => $project->service]);
            $left = $project->tasks()->whereNotIn('service', $project->services)->with('project')->get();
            $left->each(fn ($t) => $tasks->update($t, ['service' => $project->service], $this->me()));
            // The checklists follow the groups. What was ticked stays, as a record.
            $project->checks()->whereNotNull('service')->whereNotIn('service', $project->services)->whereNull('done_at')->delete();
            if ($type !== $project->type) {
                Phases::changeType($project, $type, array_values(array_filter($before, fn ($g) => in_array($g, Phases::groupsOf($project), true))));
            }
            Phases::addChecks($project, array_values(array_filter(Phases::groupsOf($project), fn ($g) => ! in_array($g, $before, true))));

            return [$left->count(), $list->add($project, (array) $request->input('templates', []), $this->me())];
        });
        $recurring->run($project->id);
        $also = ($moved ? " $moved ".($moved === 1 ? 'task' : 'tasks').' moved to '.WorkGroup::label($project->service).'.' : '')
            .($added ? " $added ".($project->type === 'recurring' ? 'recurring ' : '').($added === 1 ? 'task' : 'tasks').' added.' : '');
        Audit::log('project updated', $project->name, ['members' => $project->members()->pluck('name')->all()]);

        // A manager who takes themselves off the project can no longer open it.
        return Project::visibleTo($this->me())->whereKey($id)->exists()
            ? redirect()->route('projects.show', $id)->with('ok', "Project saved.$also")
            : redirect()->route('projects.index')->with('ok', 'Project saved. You are no longer a member of it.');
    }

    private function lists(?Project $project = null): array
    {
        return ['groups' => WorkList::groups($project), 'has' => $project ? WorkList::has($project) : [], 'clients' => Organization::visibleTo($this->me())->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $project?->organization_id))->orderBy('name')->get(), 'people' => $this->people()];
    }

    private function validated(Request $request, ?Project $project = null): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'organization_id' => ['nullable', 'integer', Rule::exists('organizations', 'id')],
            'services' => ['required', 'array'],
            'services.*' => [Rule::in(WorkList::groups($project)->pluck('slug')->all())],
            'subgroups' => ['nullable', 'array'],
            'subgroups.*' => ['integer'],
            'templates' => ['nullable', 'array'],
            'templates.*' => ['integer'],
            'type' => ['required', Rule::in(array_keys(config('teams.project_types')))],
            'description' => ['nullable', 'string', 'max:10000'],
            'manager_id' => $this->personRule(),
            'start_date' => ['nullable', new Day],
            'due_date' => ['nullable', new Day, $request->filled('start_date') ? 'after_or_equal:start_date' : 'bail'],
        ], ['services.required' => 'Choose at least one group.', 'type.required' => 'Choose Recurring or Non-recurring.'], ['organization_id' => 'client', 'due_date' => 'due date', 'start_date' => 'start date']);
        if ($project && $d['type'] !== $project->type && $d['type'] === 'non_recurring' && $n = $project->recurring()->where('is_active', true)->count()) {
            throw ValidationException::withMessages(['type' => "This project still has $n recurring ".Str::plural('task', $n).'. Pause or remove '.($n === 1 ? 'it' : 'them').' on the Recurring tab first.']);
        }
        // The main group comes first, and stays the main one for as long as the project has it.
        $d['services'] = collect($d['services'])->unique()->sortBy(fn ($s) => $s === $project?->service ? 0 : 1)->values()->all();
        $d['subgroups'] = WorkList::check($d['type'], $d['services'], array_map('intval', $d['subgroups'] ?? []), $project);
        unset($d['templates']);

        return $d;
    }

    private function syncMembers(Project $project, Request $request): void
    {
        $ids = User::staff()->whereKey((array) $request->input('members', []))->pluck('id')->push($project->manager_id)->filter()->unique();
        // Off the project they couldn't open their own tasks any more, and nobody would see that the work had stopped.
        $working = $project->tasks()->open()->with('assignee', 'reviewer')->get()->flatMap(fn ($t) => array_filter([$t->assignee, $t->reviewer]))
            ->reject(fn ($u) => $ids->contains($u->id) || $u->allows('all_projects'));
        if ($stuck = $working->firstWhere('is_active', true)) {
            $n = $project->tasks()->open()->where(fn ($q) => $q->where('assignee_id', $stuck->id)->orWhere('reviewer_id', $stuck->id))->count();
            throw ValidationException::withMessages(['members' => "{$stuck->name} still has $n open ".Str::plural('task', $n).' to do or review in this project. Give '.($n === 1 ? 'it' : 'them').' to someone else first, or keep '.$stuck->name.' as a member.']);
        }
        $ids = $ids->concat($working->pluck('id'))->unique(); // switched off, so not in the form's list
        $project->members()->sync($ids->all());
    }
}
