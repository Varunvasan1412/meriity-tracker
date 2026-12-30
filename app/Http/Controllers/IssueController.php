<?php

namespace App\Http\Controllers;

use App\Models\Issue;
use App\Models\Organization;
use App\Models\Project;
use App\Models\WorkEvent;
use App\Rules\Day;
use App\Support\TaskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Client issues and requests. For now the team logs them (from a call, WhatsApp or email); the client portal will
 * add the client's own form. Nothing becomes a task until someone triages it.
 */
class IssueController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status', 'open');
        $issues = Issue::visibleTo($this->me())->with('organization', 'project', 'owner')
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'waiting', fn ($q) => $q->undecided())
            ->when($status === 'unowned', fn ($q) => $q->open()->unowned())
            ->when($status === 'unseen', fn ($q) => $q->open()->unseenBy($this->me()))
            ->when(array_key_exists($status, config('teams.issue_statuses')), fn ($q) => $q->where('status', $status))
            ->when($this->service(), fn ($q, $v) => $q->whereHas('project', fn ($p) => $p->inService($v)))
            ->when($request->query('client'), fn ($q, $v) => $q->where('organization_id', $v))
            ->when(array_key_exists((string) $request->query('type'), config('teams.issue_types')), fn ($q) => $q->where('type', $request->query('type')))
            ->when(array_key_exists((string) $request->query('severity'), config('teams.priorities')), fn ($q) => $q->where('severity', $request->query('severity')))
            ->orderByRaw("CASE status WHEN 'new' THEN 0 WHEN 'triage' THEN 1 ELSE 2 END")->orderBy('severity')->orderByDesc('id')->paginate(40)->withQueryString();

        $me = $this->me();
        $mine = fn () => Issue::visibleTo($me)->open();
        $ids = $issues->pluck('id');

        return view('issues.index', [
            'open' => $mine()->count(),
            'undecided' => $me->allows('assign') ? $mine()->undecided()->count() : 0,
            'unseen' => $me->allows('assign') ? 0 : $mine()->unseenBy($me)->count(),
            // The rows the number in the menu counts: the same rule as Issue::badge().
            'marks' => Issue::whereKey($ids)->open()->when($me->allows('assign'), fn ($q) => $q->undecided(), fn ($q) => $q->unseenBy($me))->pluck('id'),
            'decides' => $me->allows('assign'),
            'finished' => $me->allows('assign') ? Issue::whereKey($ids)->workDone()->pluck('id') : collect(),
            'issues' => $issues, 'status' => $status, 'clients' => Organization::visibleTo($me)->orderBy('name')->get(),
        ]);
    }

    public function create()
    {
        return view('issues.create', $this->lists());
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'organization_id' => ['required', 'integer'],
            'project_id' => ['nullable', 'integer'],
            'type' => ['required', Rule::in(array_keys(config('teams.issue_types')))],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:20000'],
            'expected' => ['nullable', 'string', 'max:5000'],
            'page_url' => $this->webAddress($request, 'page_url'),
            'severity' => ['required', Rule::in(array_keys(config('teams.priorities')))],
            'raised_by' => ['nullable', 'string', 'max:120'],
        ], [], ['organization_id' => 'client', 'project_id' => 'project', 'page_url' => 'page address', 'title' => 'summary']);
        $client = Organization::visibleTo($this->me())->findOrFail($d['organization_id']);
        $this->checkProject($d['project_id'] ?? null, $client->id);

        $issue = DB::transaction(function () use ($d) {
            $issue = Issue::create([...$d, 'status' => 'new', 'created_by' => $this->me()->id]);
            WorkEvent::record($issue, $this->me(), 'created', null, null, null, ['type' => $issue->type, 'severity' => $issue->severity]);

            return $issue;
        });

        return redirect()->route('issues.show', $issue)->with('ok', "{$issue->ref()} logged.");
    }

    public function show(int $id)
    {
        $issue = $this->issue($id);
        $issue->load('owner', 'creator', 'comments.user', 'attachments.user', 'tasks.assignee', 'tasks.project');
        $me = $this->me();
        $wasNew = Issue::whereKey($id)->unseenBy($me)->exists();
        if ($wasNew) {
            Issue::markSeen($me, [$id]);
        }

        return view('issues.show', ['issue' => $issue, 'events' => $issue->events()->with('user')->limit(100)->get(), 'canTriage' => $me->allows('assign'), 'wasNew' => $wasNew, 'lastTask' => (int) $issue->tasks()->withTrashed()->max('id'),
            'finished' => $me->allows('assign') && Issue::whereKey($id)->workDone()->exists()] + $this->lists());
    }

    /** Everything in the list, without opening each one. */
    public function seen(): RedirectResponse
    {
        $me = $this->me();
        $ids = Issue::visibleTo($me)->open()->unseenBy($me)->pluck('id');
        if ($ids->isNotEmpty()) {
            Issue::markSeen($me, $ids);
        }

        return back();
    }

    /** One click once the work is done and checked. Never automatic: the client is told it is resolved. */
    public function resolve(int $id): RedirectResponse
    {
        $issue = $this->issue($id);
        if ($issue->isOpen()) {
            if (! Issue::whereKey($id)->workDone()->exists()) {
                return redirect()->route('issues.show', $id)->with('error', 'A task from this request is still open, so it was not resolved.');
            }
            DB::transaction(fn () => $this->apply($issue, ['status' => 'resolved']));
        }

        return redirect()->route('issues.show', $id)->with('ok', 'Marked as resolved.');
    }

    /** Triage: type, severity, project, owner and status. */
    public function update(Request $request, int $id): RedirectResponse
    {
        $issue = $this->issue($id);
        $d = $request->validate([
            'type' => ['required', Rule::in(array_keys(config('teams.issue_types')))],
            'severity' => ['required', Rule::in(array_keys(config('teams.priorities')))],
            'status' => ['required', Rule::in(array_keys(config('teams.issue_statuses')))],
            'project_id' => ['nullable', 'integer'],
            'owner_id' => (int) $request->input('owner_id') === (int) $issue->owner_id ? ['nullable', 'integer'] : $this->personRule(),
            'note' => ['nullable', 'string', 'max:400', Rule::requiredIf($request->input('status') === 'declined' && $issue->status !== 'declined')],
        ], ['note.required' => 'Say why this is declined, so the client can be told.'], ['project_id' => 'project', 'owner_id' => 'owner']);
        if ((int) ($d['project_id'] ?? 0) !== (int) $issue->project_id) {
            $this->checkProject($d['project_id'] ?? null, $issue->organization_id);
        }
        DB::transaction(fn () => $this->apply($issue, $d));

        return Issue::visibleTo($this->me())->whereKey($id)->exists()
            ? redirect()->route('issues.show', $id)->with('ok', 'Saved.')
            : redirect()->route('issues.index')->with('ok', 'Saved.');
    }

    /** Convert to task: carries over the title, details, severity and a link both ways. */
    public function convert(Request $request, int $id, TaskService $tasks): RedirectResponse
    {
        $issue = $this->issue($id);
        $d = $request->validateWithBag('convert', [
            'title' => ['required', 'string', 'max:200'],
            'project_id' => ['required', 'integer'],
            'service' => $this->serviceRule(),
            'assignee_id' => $this->personRule(),
            'reviewer_id' => $this->personRule(),
            'priority' => ['required', Rule::in(array_keys(config('teams.priorities')))],
            'due_date' => ['nullable', new Day],
        ], ['project_id.required' => 'Choose a project.'], ['assignee_id' => 'assignee', 'due_date' => 'due date']);
        $project = $this->checkProject($d['project_id'], $issue->organization_id);

        $task = DB::transaction(function () use ($request, $issue, $d, $project, $tasks) {
            // The form says which task was the newest when it was opened. A newer one means a double click or someone else.
            Issue::whereKey($issue->id)->lockForUpdate()->value('id');
            $newest = $issue->tasks()->withTrashed()->orderByDesc('id')->first();
            if ($newest && $newest->id > $request->integer('after')) {
                return $newest;
            }
            $about = array_filter([
                $issue->description,
                $issue->expected ? "Expected: {$issue->expected}" : null,
                $issue->page_url ? "Page: {$issue->page_url}" : null,
            ]);
            $task = $tasks->create($project, [...$d, 'description' => implode("\n\n", $about)], $this->me(), $issue);
            WorkEvent::record($issue, $this->me(), 'converted', null, $task->ref(), null, ['task_id' => $task->id]);
            $this->apply($issue, [
                'project_id' => $issue->project_id ?? $project->id,
                'owner_id' => $issue->owner_id ?? $this->me()->id,
                'status' => in_array($issue->status, ['new', 'triage', 'needs_info', 'resolved', 'declined'], true) ? 'accepted' : $issue->status,
            ]);

            return $task;
        });

        if (! $task->wasRecentlyCreated) {
            return redirect()->route('issues.show', $issue->id)->with('info', "{$task->ref()} was just created from this request, so nothing was added. If you need one more task, choose Add another task.");
        }

        return redirect()->route('tasks.show', $task)->with('ok', "{$task->ref()} created from {$issue->ref()}.");
    }

    private function apply(Issue $issue, array $d): void
    {
        $note = $d['note'] ?? null;
        foreach (['type', 'severity', 'status'] as $f) {
            if (isset($d[$f]) && (string) $issue->$f !== (string) $d[$f]) {
                WorkEvent::record($issue, $this->me(), $f, $issue->$f, $d[$f], $f === 'status' ? $note : null);
                $issue->$f = $d[$f];
            }
        }
        foreach (['project_id' => ['project', Project::class], 'owner_id' => ['owner', \App\Models\User::class]] as $f => [$type, $model]) {
            if (array_key_exists($f, $d) && (int) $issue->$f !== (int) $d[$f]) {
                $names = $model::whereKey(array_filter([$issue->$f, $d[$f]]))->pluck('name', 'id');
                WorkEvent::record($issue, $this->me(), $type, $names[$issue->$f] ?? null, $names[$d[$f]] ?? null, null, ['to' => $d[$f]]);
                $issue->$f = $d[$f] ?: null;
            }
        }
        $issue->acknowledged_at ??= $issue->status === 'new' && ! $issue->isDirty() ? null : now();
        $issue->resolved_at = $issue->isOpen() ? null : ($issue->resolved_at ?? now());
        $issue->save();
    }

    /** The project must be one you can open and belong to the same client. */
    private function checkProject(?int $projectId, int $clientId): ?Project
    {
        if (! $projectId) {
            return null;
        }
        $project = Project::visibleTo($this->me())->where('organization_id', $clientId)->find($projectId);
        if (! $project) {
            throw ValidationException::withMessages(['project_id' => 'Choose one of this client\'s projects.']);
        }

        return $project;
    }

    private function lists(): array
    {
        $me = $this->me();

        return [
            'clients' => Organization::visibleTo($me)->where('is_active', true)->orderBy('name')->get(),
            'projects' => Project::visibleTo($me)->whereNotNull('organization_id')->orderBy('name')->get(['id', 'name', 'organization_id', 'service', 'services']),
            'people' => $this->people(),
        ];
    }
}
