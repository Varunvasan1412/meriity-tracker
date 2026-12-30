<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Workload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Who is booked for the next 7 days, and who could take the work nobody has. */
class WorkloadController extends Controller
{
    public function index()
    {
        $me = $this->me();
        $people = $this->people()->load('projects:id');
        if (! $me->allows('all_projects')) {
            $mine = $me->projects()->pluck('projects.id');
            $people = $people->filter(fn ($u) => $u->projects->pluck('id')->intersect($mine)->isNotEmpty() || $u->id === $me->id)->values();
        }
        $service = $this->service();
        if ($service) {
            $in = Project::visibleTo($me)->inService($service)->open()->pluck('id');
            $people = $people->filter(fn ($u) => $u->projects->pluck('id')->intersect($in)->isNotEmpty())->values();
        }
        $load = Workload::of($people);
        $done = [];
        foreach (Task::where('status', 'completed')->whereNotNull('category')->whereIn('assignee_id', $people->pluck('id'))->where('completed_at', '>', now()->subDays(180))
            ->selectRaw('assignee_id, category, count(*) as n')->groupBy('assignee_id', 'category')->toBase()->get() as $r) {
            $done[$r->assignee_id][$r->category] = (int) $r->n;
        }
        $free = Task::visibleTo($me)->live()->open()->inService($service)->unowned()->where('status', '<>', 'backlog')->with('assignee', 'project.organization', 'project.members')->orderBy('priority')->orderByRaw('due_date IS NULL')->orderBy('due_date')->limit(30)->get();
        $suggest = $free->mapWithKeys(fn ($t) => [$t->id => Workload::suggest($t, $t->project->members->where('is_active', true), $load, $done)]);
        // Late or due soon on an overbooked person: what a lead could move.
        $over = collect($load)->filter(fn ($l) => $l['level'] === 'risk')->keys();
        $move = Task::visibleTo($me)->live()->inService($service)->whereIn('assignee_id', $over)->whereIn('status', ['ready'])->whereNotNull('due_date')->with('project.organization', 'project.members', 'assignee')->orderByDesc('priority')->orderByDesc('due_date')->limit(8)->get()
            ->map(fn ($t) => [$t, Workload::suggest($t, $t->project->members->where('is_active', true)->where('id', '<>', $t->assignee_id), $load, $done)])->filter(fn ($r) => $r[1])->values();

        return view('workload', ['people' => $people->sortByDesc(fn ($u) => $load[$u->id]['percent'])->values(), 'load' => $load, 'free' => $free, 'suggest' => $suggest, 'move' => $move, 'service' => $service]);
    }

    /** One press from this page: give the task to the suggested person. */
    public function assign(Request $request, int $id, \App\Support\TaskService $tasks): RedirectResponse
    {
        $d = $request->validate(['assignee_id' => ['required', ...array_slice($this->personRule(), 1)]]);
        $task = $this->task($id);
        $tasks->update($task, $d, $this->me());
        $person = User::find($d['assignee_id']);

        return back()->with('ok', "{$task->ref()} is now with {$person->name}.".(($w = Workload::warning($person)) ? " $w" : ''));
    }
}
