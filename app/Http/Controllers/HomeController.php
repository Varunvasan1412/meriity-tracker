<?php

namespace App\Http\Controllers;

use App\Models\Issue;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\Dates;
use App\Support\MyDay;
use App\Support\Workload;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class HomeController extends Controller
{
    public function index()
    {
        if (! auth()->check()) {
            return view('landing');
        }
        session()->reflash(); // a "Done" message on its way here belongs on the page after

        return redirect()->route($this->me()->isClient() ? 'portal.home' : ($this->me()->allows('assign') ? 'overview' : 'my-day'));
    }

    /** What to work on, in the suggested order or in the order this person chose for today. */
    public function myDay()
    {
        $me = $this->me();
        $day = new MyDay($me);
        $done = Task::visibleTo($me)->where('assignee_id', $me->id)->where('completed_at', '>=', Dates::weekStart())->with('project.organization')->latest('completed_at')->get();
        $open = $day->focus->concat($day->recent)->concat($day->upcoming)->concat($day->later)->concat($day->waiting);
        $sunday = Dates::now()->endOfWeek(CarbonInterface::SUNDAY)->toDateString();

        return view('my-day', [
            'me' => $me,
            'day' => $day,
            'done' => $done,
            // This week's plan: what is finished, plus what is late or due by Sunday or already in focus.
            'planned' => $done->count() + $open->filter(fn ($t) => $day->focus->contains($t) || ($t->due_date && $t->due_date->format('Y-m-d') <= $sunday))->count(),
            'week' => $this->week($open),
            'ahead' => $open->filter(fn ($t) => $t->due_date)->values(),
            'load' => Workload::of(collect([$me]))[$me->id],
            'reviews' => Task::visibleTo($me)->live()->where('reviewer_id', $me->id)->where('status', 'under_review')->with(['project.organization', 'assignee'])->orderBy('priority')->orderBy('due_date')->get(),
        ]);
    }

    /** Move one task up or down in today's own order. Tomorrow starts from the suggested order again. */
    public function order(Request $request): RedirectResponse
    {
        $d = $request->validate(['id' => ['required', 'integer'], 'to' => ['required', 'in:up,down']]);
        $me = $this->me();
        $ids = (new MyDay($me))->focus->pluck('id')->all();
        $at = array_search((int) $d['id'], $ids, true);
        $swap = $d['to'] === 'up' ? $at - 1 : $at + 1;
        if ($at !== false && isset($ids[$swap])) {
            [$ids[$at], $ids[$swap]] = [$ids[$swap], $ids[$at]];
            DB::transaction(function () use ($ids) {
                foreach ($ids as $i => $id) {
                    DB::table('tasks')->where('id', $id)->update(['focus_rank' => $i, 'focus_on' => Dates::today()]);
                }
            });
        }

        return redirect()->route('my-day');
    }

    /** Monday to Sunday with the number of open tasks due each day. */
    private function week(Collection $tasks): array
    {
        $monday = Dates::now()->startOfWeek(CarbonInterface::MONDAY);
        $due = $tasks->countBy(fn ($t) => $t->due_date?->format('Y-m-d') ?? '');

        return array_map(fn ($i) => [$d = $monday->copy()->addDays($i), $due[$d->toDateString()] ?? 0], range(0, 6));
    }

    /** The first screen for managers: what needs a decision, then projects, people and dates. */
    public function overview()
    {
        $me = $this->me();
        $today = Dates::today();
        $service = $this->service();
        $projects = Project::visibleTo($me)->open()->inService($service)->withCounts()->withMax('tasks as last_touched', 'updated_at')->with('organization', 'manager')->orderBy('name')->get();
        $ids = $projects->pluck('id');
        $tasks = Task::whereIn('project_id', $ids)->inService($service)->open()->with('project.organization', 'assignee')->orderBy('priority')->orderBy('due_date')->get();
        $issues = Issue::visibleTo($me)->open()->when($service, fn ($q) => $q->whereHas('project', fn ($p) => $p->inService($service)))->with('organization', 'owner')->orderBy('severity')->orderBy('id')->get();
        $overdue = $tasks->filter->isOverdue();
        $waiting = $tasks->filter(fn ($t) => $t->status === 'client_review' || ($t->status === 'blocked' && $t->blocked_reason === 'client'));

        $rank = ['risk' => 0, 'watch' => 1, 'good' => 2, 'idle' => 3];
        $projects->each(fn ($p) => $p->setRelation('healthInfo', collect($p->health())));

        $staff = User::staff()->active()
            ->when($service || ! $me->allows('all_projects'), fn ($q) => $q->whereHas('projects', fn ($p) => $p->whereIn('projects.id', $ids)))
            ->orderBy('name')->get();
        $load = Workload::of($staff);

        // Tasks finished in each of the last 8 weeks, Monday to Sunday in the team's time zone.
        $first = Dates::now()->startOfWeek(CarbonInterface::MONDAY)->subWeeks(7);
        $finished = Task::visibleTo($me)->inService($service)->where('completed_at', '>=', $first->copy()->utc())->pluck('completed_at')
            ->countBy(fn ($at) => $at->copy()->setTimezone(config('teams.timezone'))->startOfWeek(CarbonInterface::MONDAY)->toDateString());
        $weeks = array_map(fn ($i) => [($w = $first->copy()->addWeeks($i))->format('j M'), $finished[$w->toDateString()] ?? 0, 'Week of '.$w->format('j F')], range(0, 7));
        $scores = $projects->map(fn ($p) => $p->healthInfo[3])->filter(fn ($s) => $s !== null);

        return view('overview', [
            'service' => $service,
            'projects' => $projects->sortBy(fn ($p) => [$rank[$p->healthInfo[0]], $p->healthInfo[3] ?? 101, $p->due_date?->format('Y-m-d') ?? '9999'])->values(),
            'stats' => [
                'active' => $projects->where('status', 'active')->count(),
                'health' => $scores->isEmpty() ? null : (int) round($scores->avg()),
                'overdue' => $overdue->count(),
                'critical' => $tasks->where('priority', 0)->count(),
                'critical_requests' => $issues->where('severity', 0)->count(),
                'waiting' => $waiting->count(),
            ],
            'attention' => [
                'new' => $issues->whereIn('status', Issue::UNDECIDED)->values(), // the same rule as the number in the menu
                'unowned' => $issues->whereNotIn('status', Issue::UNDECIDED)->reject(fn ($i) => $i->owner?->is_active)->values(),
                'overdue' => $overdue->values(),
                'waiting' => $waiting->values(),
                'blocked' => $tasks->where('status', 'blocked')->diff($waiting)->values(),
                'unassigned' => $tasks->filter->isUnowned()->where('status', '<>', 'backlog')->values(),
                'quiet' => $projects->where('status', 'active')->filter(fn ($p) => $p->tasks_count > $p->done_count && $p->last_touched && $p->last_touched < now()->subDays(7)->toDateTimeString())->values(),
            ],
            'people' => $staff->map(fn ($u) => ['user' => $u, 'load' => $load[$u->id]])->sortByDesc('load.percent')->take(10)->values(),
            'weeks' => $weeks,
            'week' => $this->week($tasks),
            'upcoming' => $tasks->filter(fn ($t) => $t->due_date && $t->due_date->format('Y-m-d') >= $today && $t->due_date->format('Y-m-d') <= Dates::inDays(7))
                ->sortBy(fn ($t) => [$t->due_date->format('Y-m-d'), $t->priority])->values(),
        ]);
    }
}
