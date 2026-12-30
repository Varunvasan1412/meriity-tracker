<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Rules\Day;
use App\Support\Ai;
use App\Support\Notes;
use App\Support\TaskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Clear your head: read them into drafts, let the person check, then create. */
class NotesController extends Controller
{
    public function show()
    {
        // Back here because something was missing: show the tasks as they were filled in, not an empty page.
        $kept = array_filter((array) old('tasks'), 'is_array');
        $text = fn ($v) => is_string($v) ? $v : null;
        $drafts = $kept ? array_map(fn ($t) => array_map($text, $t) + ['title' => '', 'project_id' => null, 'service' => null, 'assignee_id' => null, 'priority' => 2, 'due_date' => null, 'estimate_hours' => null, 'description' => null, 'unknown_project' => null, 'named' => null], array_values($kept)) : null;

        return $this->page((string) $text(old('text')), $drafts, null, false);
    }

    public function read(Request $request)
    {
        $d = $request->validate(['text' => ['required', 'string', 'max:12000'], 'project_id' => ['nullable', 'integer']], [], ['text' => 'list']);
        $me = $this->me();
        $projects = $this->projects();
        $projectId = $projects->contains('id', $d['project_id'] ?? 0) ? (int) $d['project_id'] : ($projects->count() === 1 ? $projects->first()->id : null);
        $people = $this->people();
        $drafts = Ai::isOn() ? Ai::tasks($d['text'], $me, $projects, $me->allows('assign') ? $people : collect([$me]), $projectId) : null; // null when the service is off or didn't answer

        return $this->page($d['text'], $drafts ?? Notes::read($d['text'], $me, $projects, $people, $projectId), $projectId, $drafts !== null);
    }

    public function store(Request $request, TaskService $tasks): RedirectResponse
    {
        $me = $this->me();
        $rows = array_filter((array) $request->input('tasks'), fn ($t) => is_array($t) && ! empty($t['on']));
        if (! $rows) {
            return redirect()->route('notes')->with('info', 'No tasks were ticked, so none were created.');
        }
        $request->merge(['tasks' => array_values($rows)]);
        $d = $request->validate([
            'tasks' => ['array', 'max:40'],
            'tasks.*.title' => ['required', 'string', 'max:200'],
            'tasks.*.project_id' => ['required', 'integer', Rule::in($this->projects()->pluck('id'))],
            'tasks.*.service' => $this->serviceRule(),
            'tasks.*.assignee_id' => $this->personRule(),
            'tasks.*.priority' => ['required', Rule::in(array_keys(config('teams.priorities')))],
            'tasks.*.due_date' => ['nullable', new Day],
            'tasks.*.estimate_hours' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'tasks.*.description' => ['nullable', 'string', 'max:20000'],
        ], ['tasks.*.project_id.required' => 'Choose a project for every task you want to create.', 'tasks.*.title.required' => 'Every task needs a name.']);
        DB::transaction(function () use ($d, $me, $tasks) {
            foreach ($d['tasks'] as $t) {
                if (! $me->allows('assign')) {
                    $t['assignee_id'] = $me->id;
                }
                $tasks->create($this->project((int) $t['project_id']), $t, $me);
            }
        });
        $n = count($d['tasks']);

        return redirect()->route('home')->with('ok', $n === 1 ? 'Task created.' : "$n tasks created.");
    }

    private function page(string $text, ?array $drafts, ?int $projectId, bool $byAi)
    {
        return view('notes.show', ['text' => $text, 'drafts' => $drafts, 'projectId' => $projectId, 'byAi' => $byAi, 'aiOn' => Ai::isOn(), 'projects' => $this->projects(), 'people' => $this->people()]);
    }

    private function projects()
    {
        return Project::visibleTo($this->me())->open()->with('organization')->orderBy('name')->get();
    }
}
