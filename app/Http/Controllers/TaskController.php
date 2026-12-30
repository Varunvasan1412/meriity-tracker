<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Rules\Day;
use App\Support\Dates;
use App\Support\TaskService;
use App\Support\WhatsApp;
use App\Support\Workload;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TaskController extends Controller
{
    /** What anyone on the task may fill in, under "Work done". */
    private const WORK = ['actual_hours' => ['nullable', 'numeric', 'min:0', 'max:9999'], 'evidence' => ['nullable', 'string', 'max:5000']];

    public function __construct(private TaskService $service) {}

    public function index(Request $request)
    {
        $me = $this->me();
        $f = $request->only('q', 'service', 'project', 'assignee', 'priority', 'status', 'due');
        $f = array_map(fn ($v) => is_string($v) ? $v : '', $f) + ['status' => 'open'];
        $calendar = $request->query('view') === 'calendar';
        if ($calendar) {
            unset($f['due']); // the month decides the dates
        }
        $like = '%'.addcslashes($f['q'] ?? '', '%_\\').'%';
        $tasks = Task::visibleTo($me)->with('project.organization', 'assignee')
            ->when($f['q'] ?? '', function ($q, $term) use ($like) {
                $id = preg_match('/^\s*(?:MER-)?0*(\d+)\s*$/i', $term, $m) ? (int) $m[1] : 0;
                $q->where(fn ($w) => $w->where('title', 'like', $like)->when($id, fn ($x) => $x->orWhere('id', $id)));
            })
            ->inService($this->service())
            ->when($f['project'] ?? '', fn ($q, $v) => $q->where('project_id', $v))
            ->when($f['assignee'] ?? '', fn ($q, $v) => match ($v) {
                'me' => $q->where('assignee_id', $me->id),
                'none' => $q->unowned(),
                default => $q->where('assignee_id', $v),
            })
            ->when(($f['priority'] ?? '') !== '', fn ($q) => $q->where('priority', (int) $f['priority']))
            ->when($f['status'] === 'open', fn ($q) => $q->open()->live())
            ->when($f['status'] === 'waiting', fn ($q) => $q->live()->waitingForClient())
            ->when(array_key_exists($f['status'], config('teams.task_statuses')), fn ($q) => $q->where('status', $f['status']))
            ->when($f['due'] ?? '', fn ($q, $v) => match ($v) {
                'late' => $q->open()->where('due_date', '<', Dates::today()),
                'today' => $q->where('due_date', Dates::today()),
                'week' => $q->whereBetween('due_date', [Dates::today(), Dates::inDays(7)]),
                'none' => $q->whereNull('due_date'),
                default => $q,
            });
        $left = ctype_digit($f['assignee'] ?? '') ? User::staff()->whereKey($f['assignee'])->where('is_active', false)->get() : [];
        $lists = ['f' => $f, 'people' => $this->people()->concat($left), 'projects' => Project::visibleTo($me)->orderBy('name')->get(['id', 'name']),
            'keep' => array_filter($f, fn ($v, $k) => $v !== '' && ! ($k === 'status' && $v === 'open'), ARRAY_FILTER_USE_BOTH)];
        if ($calendar) {
            return view('tasks.index', $lists + $this->month($request, $tasks));
        }
        $tasks = $tasks->orderByRaw("CASE WHEN status = 'completed' THEN 1 ELSE 0 END")->orderByRaw('due_date IS NULL')->orderBy('due_date')->orderBy('priority')->orderBy('id')
            ->paginate(50)->withQueryString();

        return view('tasks.index', $lists + ['tasks' => $tasks]);
    }

    /** The calendar: whole weeks, Monday to Sunday, around the month asked for. */
    private function month(Request $request, Builder $tasks): array
    {
        $asked = $request->query('month');
        $month = is_string($asked) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $asked) ? Carbon::createFromFormat('!Y-m-d', "$asked-01") : Carbon::parse(Dates::today())->startOfMonth();
        $from = $month->copy()->startOfWeek(CarbonInterface::MONDAY);
        $until = $month->copy()->endOfMonth()->endOfWeek(CarbonInterface::SUNDAY)->startOfDay();

        return [
            'month' => $month, 'from' => $from, 'until' => $until,
            'days' => (clone $tasks)->whereBetween('due_date', [$from->toDateString(), $until->toDateString()])
                ->orderByRaw("CASE WHEN status = 'completed' THEN 1 ELSE 0 END")->orderBy('priority')->orderBy('id')->limit(1000)->get()
                ->groupBy(fn ($t) => $t->due_date->toDateString()),
            'undated' => (clone $tasks)->whereNull('due_date')->count(),
        ];
    }

    /** Quick create, from the "New task" window. */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $me = $this->me();
        $d = $request->validateWithBag('quick', [
            'title' => ['required', 'string', 'max:200'],
            'project_id' => ['required', 'integer'],
            'service' => $this->serviceRule(),
            'assignee_id' => $this->personRule(),
            'priority' => ['required', Rule::in(array_keys(config('teams.priorities')))],
            'due_date' => ['nullable', new Day],
            'description' => ['nullable', 'string', 'max:20000'],
            'status' => ['sometimes', Rule::in(config('teams.quick_add'))],
        ], ['project_id.required' => 'Choose a project.', 'title.required' => 'Say what needs to be done.'], ['due_date' => 'due date', 'assignee_id' => 'assignee']);
        $project = $this->project($d['project_id']);
        if (! $me->allows('assign')) {
            $d['assignee_id'] = $me->id; // employees add work for themselves; leads and managers hand it out
        }
        $task = $this->service->create($project, $d, $me);
        if ($request->expectsJson()) { // "Add a task" under a board column
            return response()->json([
                'card' => view('components.board-card', [
                    'task' => $task->setRelation('project', $project), 'project' => $project,
                    'service' => $request->boolean('filtered') ? $task->service : null,
                ])->render(),
                // The tasks after it in the column. The page may show only some of them.
                'before' => Task::where('project_id', $project->id)->where('status', $task->status)
                    ->where('position', '>', $task->position)->orderBy('position')->pluck('id'),
            ]);
        }

        $full = $task->assignee_id && $task->assignee_id !== $me->id ? Workload::warning($task->assignee) : null;

        return back()->with('ok', trim("{$task->ref()} created. $full"))->with('ok_link', route('tasks.show', $task->id));
    }

    public function show(int $id)
    {
        $task = $this->task($id);
        $task->load('creator', 'issue', 'dependencies', 'dependents', 'comments.user', 'attachments.user', 'approvals.decider');
        $people = $this->people();

        return view('tasks.show', [
            'task' => $task,
            'events' => $task->events()->with('user')->limit(100)->get(),
            'people' => $people,
            'load' => Workload::of($people),
            'whatsApp' => WhatsApp::shareUrl("{$task->ref()} {$task->title}\n".($task->due_date ? 'Due '.$task->due_date->format('D j M')."\n" : '').route('tasks.show', $task->id)),
            'siblings' => Task::where('project_id', $task->project_id)->whereKeyNot($task->id)
                ->where(fn ($q) => $q->open()->orWhereIn('id', $task->dependencies->pluck('id')))->orderBy('id')->limit(300)->get(['id', 'title', 'status']),
            'opened' => json_encode($this->state($task)),
            // Why it came back, from the reviewer or the client. Shown at the top, as the reason for a block is.
            'back' => $task->status === 'changes_requested' ? $task->events()->where('type', 'status')->where('new_value', 'changes_requested')->with('user')->first() : null,
            'canManage' => $task->canManage($this->me()),
            'canWork' => $task->canWork($this->me()),
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $me = $this->me();
        $task = $this->task($id);
        abort_unless($task->canWork($me), 403, 'Only people working on this task can change it.');

        $rules = self::WORK;
        if ($task->canManage($me)) {
            $rules += [
                'title' => ['sometimes', 'required', 'string', 'max:200'],
                'description' => ['nullable', 'string', 'max:20000'],
                'category' => ['nullable', Rule::in(array_keys(config('teams.categories')))],
                'service' => ['sometimes', Rule::in($task->project->services)],
                'priority' => ['sometimes', 'required', Rule::in(array_keys(config('teams.priorities')))],
                'start_date' => ['nullable', new Day],
                'due_date' => ['nullable', new Day, $request->filled('start_date') ? 'after_or_equal:start_date' : 'bail'],
                'estimate_hours' => ['nullable', 'numeric', 'min:0', 'max:9999'],
                'client_visible' => ['boolean'],
                'dependencies' => ['array'],
                'dependencies.*' => ['integer', Rule::exists('tasks', 'id')->where('project_id', $task->project_id)->whereNull('deleted_at')],
                'note' => ['nullable', 'string', 'max:400'],
            ];
        }
        if ($me->allows('assign')) {
            // Someone already on the task may have left since; keeping them is allowed, choosing them anew is not.
            $keep = fn (?int $now, $given) => (int) $given === (int) $now ? ['nullable', 'integer'] : $this->personRule();
            $rules += [
                'assignee_id' => $keep($task->assignee_id, $request->input('assignee_id')),
                'reviewer_id' => $keep($task->reviewer_id, $request->input('reviewer_id')),
                'collaborators' => ['array'],
                'collaborators.*' => ['integer', Rule::exists('users', 'id')->whereIn('role', array_keys(\App\Models\User::staffRoles()))],
            ];
        }
        $d = $request->validate($rules, ['due_date.after_or_equal' => 'The due date is before the start date.'], ['due_date' => 'due date', 'start_date' => 'start date', 'actual_hours' => 'time spent', 'estimate_hours' => 'estimate']);

        // The edit form sends every list even when it is empty; an unticked list means "none".
        if ($request->boolean('full')) {
            if (isset($rules['dependencies'])) {
                $d['dependencies'] ??= [];
            }
            if (isset($rules['collaborators'])) {
                $d['collaborators'] ??= [];
            }
        }
        $note = $d['note'] ?? null;
        unset($d['note']);
        $d = $this->changed($request, $task, $d);
        $before = $task->assignee_id;
        $this->service->update($task, $d, $me, $note);
        $full = $task->assignee_id !== $before && $task->assignee_id !== $me->id ? Workload::warning(User::find($task->assignee_id)) : null;

        return redirect()->route('tasks.show', $id)->with('ok', trim("Saved. $full"));
    }

    /** Status changes, from the task page (form) and the board (drag and drop, JSON). */
    public function move(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $task = $this->task($id);
        abort_unless($task->canWork($this->me()), 403, 'Only people working on this task can move it.');
        $d = $request->validate([
            'status' => ['required', Rule::in(array_keys(config('teams.task_statuses')))],
            'before' => ['nullable', 'integer'],
            'reason' => ['nullable', Rule::in(array_keys(config('teams.blocked_reasons')))],
            'note' => ['nullable', 'string', 'max:400'],
        ] + self::WORK, [], ['actual_hours' => 'time spent']);
        $withdrawn = DB::transaction(function () use ($request, $task, $d) {
            // What was typed under "Work done" and not saved yet comes along with the button.
            if ($work = $this->changed($request, $task, array_intersect_key($d, self::WORK))) {
                $this->service->update($task, $work, $this->me());
            }

            return $this->service->move($task, $d['status'], $this->me(), $request->has('before') ? (int) $d['before'] : null, $d['reason'] ?? null, $d['note'] ?? null);
        });
        $said = 'Moved to '.config("teams.task_statuses.{$d['status']}").'.'.($withdrawn ? ' The client no longer has to approve it.' : '');

        return $request->expectsJson()
            ? response()->json(['message' => $said, 'status' => $d['status']])
            : back()->with('ok', $said);
    }

    /** A new due date, by dragging a task to another day. */
    public function due(Request $request, int $id): JsonResponse
    {
        $task = $this->task($id);
        abort_unless($task->canManage($this->me()), 403, 'Only a lead or manager can change this date.');
        $d = $request->validate(['due_date' => ['required', new Day]]);
        if ($task->start_date && $task->start_date->format('Y-m-d') > $d['due_date']) {
            throw ValidationException::withMessages(['due_date' => 'That is before the start date of '.$task->start_date->format('j M').'.']);
        }
        $this->service->update($task, $d, $this->me());

        return response()->json(['message' => 'Now due '.Dates::due($task->fresh()->due_date).'.']);
    }

    public function destroy(int $id): RedirectResponse
    {
        $task = $this->task($id);
        abort_unless($task->canManage($this->me()), 403, "Your role doesn't allow this.");
        $this->service->delete($task, $this->me());

        return redirect()->route('projects.show', $task->project_id)->with('ok', "{$task->ref()} deleted.");
    }

    /* ---------- two people with the same task open ---------- */

    /** The task as its page shows it. Each form sends this back, so we know what the person really changed. */
    private function state(Task $t): array
    {
        $dates = ['start_date' => $t->start_date?->format('Y-m-d'), 'due_date' => $t->due_date?->format('Y-m-d')];
        $lists = ['collaborators' => $t->collaborators->pluck('id')->all(), 'dependencies' => $t->dependencies()->pluck('tasks.id')->all()];
        $fields = $t->only('title', 'description', 'category', 'service', 'priority', 'estimate_hours', 'actual_hours', 'evidence', 'client_visible', 'assignee_id', 'reviewer_id');

        return array_map($this->flat(...), $fields + $dates + $lists);
    }

    private function flat(mixed $v): string
    {
        if (is_array($v)) {
            $v = array_map('intval', $v);
            sort($v);

            return implode(',', $v);
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }
        $v = trim(str_replace("\r\n", "\n", (string) $v));

        return is_numeric($v) ? (string) (float) $v : $v;
    }

    /** Leaves out what the person didn't touch, so an old page can't undo someone else's change. Both changed it: ask. */
    private function changed(Request $request, Task $task, array $d): array
    {
        $opened = json_decode($request->string('opened')->toString(), true);
        $now = is_array($opened) ? $this->state($task) : [];
        foreach (array_intersect_key($now, $d) as $field => $current) {
            $was = $opened[$field] ?? null;
            $new = $this->flat($d[$field]);
            if (! is_string($was)) {
                continue;
            }
            if ($new === $was) {
                unset($d[$field]);
            } elseif ($was !== $current && $new !== $current) {
                $name = ['assignee_id' => 'assignee', 'reviewer_id' => 'reviewer', 'actual_hours' => 'time spent', 'estimate_hours' => 'estimate', 'evidence' => 'completion evidence', 'dependencies' => 'list of tasks to finish first'][$field] ?? str_replace('_', ' ', $field);
                $says = in_array($field, ['title', 'description', 'evidence', 'actual_hours', 'estimate_hours', 'start_date', 'due_date'], true) ? ($current === '' ? ' It is empty now.' : ' It now says "'.Str::limit($current, 200).'".') : '';
                throw ValidationException::withMessages([$field => "Someone else changed the $name while you had this open.$says Save again to use yours."]);
            }
        }

        return $d;
    }
}
