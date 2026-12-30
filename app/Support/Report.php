<?php

namespace App\Support;

use App\Models\Approval;
use App\Models\Issue;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Builds reports as plain data, so the page, the PDF, the Excel workbook and a copy kept for a client all say the same thing.
 * team(): what the reader may see, with people. client(): only client-visible work, without names or internal notes.
 */
class Report
{
    public const PERIODS = [
        'today' => 'Today', 'yesterday' => 'Yesterday', 'this_week' => 'This week', 'last_week' => 'Last week',
        'this_month' => 'This month', 'last_month' => 'Last month', 'last_90' => 'Last 90 days', 'custom' => 'Choose dates',
    ];

    /** [from, to] as local dates, both included. */
    public static function range(?string $period, ?string $from = null, ?string $to = null): array
    {
        $now = Dates::now();
        $mon = CarbonInterface::MONDAY;
        [$a, $b] = match ($period) {
            'today' => [$now, $now],
            'yesterday' => [$now->copy()->subDay(), $now->copy()->subDay()],
            'last_week' => [$now->copy()->startOfWeek($mon)->subWeek(), $now->copy()->startOfWeek($mon)->subDay()],
            'this_month' => [$now->copy()->startOfMonth(), $now],
            'last_month' => [$now->copy()->startOfMonth()->subMonth(), $now->copy()->startOfMonth()->subDay()],
            'last_90' => [$now->copy()->subDays(89), $now],
            'custom' => [$from ? Carbon::parse($from) : $now->copy()->subDays(6), $to ? Carbon::parse($to) : $now],
            default => [$now->copy()->startOfWeek($mon), $now],
        };
        [$a, $b] = [$a->toDateString(), $b->toDateString()];

        return $a <= $b ? [$a, $b] : [$b, $a];
    }

    /**
     * $full adds what only the downloads show: every open task, the requests, and each project's health.
     *
     * @param array{project?: ?int, client?: ?int, person?: ?int, service?: ?string, category?: ?string, priority?: ?int} $f
     */
    public static function team(User $me, string $from, string $to, array $f = [], bool $full = false): array
    {
        if (! $me->allows('assign')) {
            $f['person'] = $me->id; // employees report on their own work
        }
        $tasks = Task::visibleTo($me)
            ->when($f['project'] ?? null, fn ($q, $v) => $q->where('project_id', $v))
            ->when($f['client'] ?? null, fn ($q, $v) => $q->whereHas('project', fn ($p) => $p->where('organization_id', $v)))
            ->inService($f['service'] ?? null)
            ->when($f['person'] ?? null, fn ($q, $v) => $q->where('assignee_id', $v))
            ->when($f['category'] ?? null, fn ($q, $v) => $q->where('category', $v))
            ->when(isset($f['priority']), fn ($q) => $q->where('priority', $f['priority']));
        $issues = Issue::visibleTo($me)
            ->when($f['project'] ?? null, fn ($q, $v) => $q->where('project_id', $v))
            ->when($f['client'] ?? null, fn ($q, $v) => $q->where('organization_id', $v))
            ->when($f['service'] ?? null, fn ($q, $v) => $q->whereHas('project', fn ($p) => $p->inService($v)))
            ->when($f['person'] ?? null, fn ($q, $v) => $q->where('owner_id', $v))
            ->when(isset($f['priority']), fn ($q) => $q->where('severity', $f['priority']));
        $approvals = Approval::visibleTo($me)->whereHas('task', fn ($q) => $q
            ->inService($f['service'] ?? null)
            ->when($f['project'] ?? null, fn ($q, $v) => $q->where('project_id', $v))
            ->when($f['client'] ?? null, fn ($q, $v) => $q->whereHas('project', fn ($p) => $p->where('organization_id', $v)))
            ->when($f['person'] ?? null, fn ($q, $v) => $q->where('assignee_id', $v)));

        [$a, $b] = self::bounds($from, $to);
        $done = (clone $tasks)->whereBetween('completed_at', [$a, $b])->where('status', 'completed')->with('project.organization', 'assignee')->orderByDesc('completed_at')->get();
        $days = self::days($from, $to);
        [$pa, $pb] = self::bounds(self::shift($from, -$days), self::shift($to, -$days));
        $before = (clone $tasks)->whereBetween('completed_at', [$pa, $pb])->where('status', 'completed')->get(['id', 'due_date', 'completed_at', 'actual_hours']);
        $solvedBefore = (clone $issues)->where('status', 'resolved')->whereBetween('resolved_at', [$pa, $pb])->get();
        $answeredBefore = (clone $approvals)->whereBetween('decided_at', [$pa, $pb])->whereIn('status', ['approved', 'changes'])->get();
        $open = (clone $tasks)->open()->live()->with('project.organization', 'assignee')->orderByRaw('due_date IS NULL')->orderBy('due_date')->orderBy('priority')->get();
        $solved = (clone $issues)->where('status', 'resolved')->whereBetween('resolved_at', [$a, $b])->get();
        $answered = (clone $approvals)->whereBetween('decided_at', [$a, $b])->whereIn('status', ['approved', 'changes'])->get();
        $overdue = $open->filter->isOverdue()->values();
        $blocked = $open->where('status', 'blocked')->values();
        $next = $open->filter(fn ($t) => $t->due_date && $t->due_date->format('Y-m-d') >= Dates::today() && $t->due_date->format('Y-m-d') <= Dates::inDays(7))->values();
        $onTime = self::onTime($done);
        $row = fn ($t) => ['id' => $t->id, 'ref' => $t->ref(), 'title' => $t->title, 'project' => $t->project->name, 'client' => $t->project->organization?->name, 'person' => $t->assignee?->name,
            'priority' => $t->priority, 'category' => $t->category, 'service' => $t->service, 'status' => $t->status, 'estimate' => $t->estimate_hours !== null ? (float) $t->estimate_hours : null, 'due' => $t->due_date?->format('Y-m-d'), 'done' => $t->completed_at ? self::local($t->completed_at) : null,
            'late' => $t->completed_at ? self::wasLate($t) : $t->isOverdue(), 'hours' => $t->actual_hours !== null ? (float) $t->actual_hours : null, 'why' => $t->status === 'blocked' ? config("teams.blocked_reasons.{$t->blocked_reason}") : null];
        $group = fn (callable $by) => $done->groupBy($by)->map(fn ($g, $name) => ['name' => (string) $name, 'done' => $g->count(), 'on_time' => self::onTime($g), 'hours' => round((float) $g->sum('actual_hours'), 1)])->sortByDesc('done')->values()->all();
        $hours = fn (Collection $c, string $end) => $c->isEmpty() ? null : (int) round($c->avg(fn ($x) => $x->created_at->diffInHours($x->$end)));

        $r = [
            'from' => $from, 'to' => $to, 'label' => self::label($from, $to), 'label_before' => self::label(self::shift($from, -$days), self::shift($to, -$days)),
            'numbers' => [
                'done' => $done->count(), 'done_before' => $before->count(), 'on_time' => $onTime, 'on_time_before' => self::onTime($before),
                'created' => (clone $tasks)->whereBetween('created_at', [$a, $b])->count(), 'overdue' => $overdue->count(), 'blocked' => $blocked->count(), 'open' => $open->count(),
                'hours' => round((float) $done->sum('actual_hours'), 1),
                'requests_new' => (clone $issues)->whereBetween('created_at', [$a, $b])->count(), 'requests_solved' => $solved->count(), 'solve_hours' => $hours($solved, 'resolved_at'),
                'approvals_answered' => $answered->count(), 'approvals_waiting' => (clone $approvals)->open()->count(), 'approval_hours' => $hours($answered, 'decided_at'),
                'created_before' => (clone $tasks)->whereBetween('created_at', [$pa, $pb])->count(), 'hours_before' => round((float) $before->sum('actual_hours'), 1),
                'requests_new_before' => (clone $issues)->whereBetween('created_at', [$pa, $pb])->count(), 'requests_solved_before' => $solvedBefore->count(), 'solve_hours_before' => $hours($solvedBefore, 'resolved_at'),
                'approvals_answered_before' => $answeredBefore->count(), 'approval_hours_before' => $hours($answeredBefore, 'decided_at'),
            ],
            'trend' => self::trend($done, $from, $to),
            'projects' => $group(fn ($t) => $t->project->name),
            'people' => empty($f['person']) ? $group(fn ($t) => $t->assignee?->name ?? 'Nobody') : [],
            'categories' => $group(fn ($t) => $t->category ? config("teams.categories.{$t->category}") : 'No category'),
            'done' => $done->take(200)->map($row)->all(),
            'overdue' => $overdue->take(50)->map($row)->all(),
            'blocked' => $blocked->take(50)->map($row)->all(),
            'next' => $next->take(50)->map($row)->all(),
        ];

        $r += ['words' => self::words($r)];
        if (! $full) {
            return $r;
        }

        // Health is about whole projects, so it is left out of a report on one person's or one kind of work.
        $health = array_filter([$f['person'] ?? null, $f['category'] ?? null, $f['priority'] ?? null], fn ($v) => $v !== null) ? collect() : Project::visibleTo($me)->open()->withCounts()->with('organization', 'manager')
            ->when($f['project'] ?? null, fn ($q, $v) => $q->whereKey($v))->when($f['client'] ?? null, fn ($q, $v) => $q->where('organization_id', $v))->inService($f['service'] ?? null)->orderBy('name')->get();
        $doneIn = $done->countBy('project_id');
        $asked = (clone $approvals)->open()->with('task', 'organization')->oldest('id')->get();
        $r['done'] = $done->take(5000)->map($row)->all();
        $r['open'] = $open->take(5000)->map($row)->all();
        $r['health'] = $health->map(function ($p) use ($doneIn) {
            [$level, $label, $why, $score] = $p->health();

            return ['name' => $p->name, 'client' => $p->organization?->name, 'manager' => $p->manager?->name, 'level' => $level, 'label' => $label, 'why' => $why, 'score' => $score, 'progress' => $p->progress(), 'done' => $p->done_count, 'tasks' => $p->tasks_count,
                'finished' => $doneIn[$p->id] ?? 0, 'overdue' => $p->overdue_count, 'blocked' => $p->blocked_count, 'due' => $p->due_date?->format('Y-m-d')];
        })->sortBy(fn ($p) => [['risk' => 0, 'watch' => 1, 'good' => 2, 'idle' => 3][$p['level']], $p['score'] ?? 101, $p['name']])->values()->all();
        $r['requests'] = (clone $issues)->where(fn ($q) => $q->whereBetween('created_at', [$a, $b])->orWhereBetween('resolved_at', [$a, $b])->orWhere(fn ($o) => $o->open()))->with('organization', 'project', 'owner')->orderByDesc('id')->limit(5000)->get()
            ->map(fn ($i) => ['id' => $i->id, 'ref' => $i->ref(), 'title' => $i->title, 'client' => $i->organization?->name, 'project' => $i->project?->name, 'type' => $i->type, 'severity' => $i->severity, 'status' => $i->status, 'person' => $i->owner?->name,
                'received' => self::local($i->created_at), 'done' => $i->status === 'resolved' && $i->resolved_at ? self::local($i->resolved_at) : null, 'hours' => $i->status === 'resolved' && $i->resolved_at ? (int) $i->created_at->diffInHours($i->resolved_at) : null])->all();
        $r['actions'] = self::actions($open, $asked);
        $r['headline'] = self::headline($r);

        return $r;
    }

    /**
     * What a client is told. Built only from work marked client-visible in their own running projects, and only from
     * projects that $me can open: a team lead reports on their own projects, not on everything the client has.
     */
    public static function client(User $me, Organization $org, ?Project $project, string $from, string $to): array
    {
        [$a, $b] = self::bounds($from, $to);
        $tasks = Task::where('client_visible', true)->whereHas('project', fn ($p) => $p->visibleTo($me)->where('organization_id', $org->id)->whereNotIn('status', ['planning', 'archived'])->when($project, fn ($q) => $q->whereKey($project->id)))->with('project');
        $issues = Issue::visibleTo($me)->where('organization_id', $org->id)->when($project, fn ($q) => $q->where('project_id', $project->id));
        $done = (clone $tasks)->where('status', 'completed')->whereBetween('completed_at', [$a, $b])->orderByDesc('completed_at')->get();
        $days = self::days($from, $to);
        [$pa, $pb] = self::bounds(self::shift($from, -$days), self::shift($to, -$days));
        $all = (clone $tasks)->get(['id', 'project_id', 'status'])->groupBy(fn ($t) => $t->project->name)->sortKeys();
        $open = (clone $tasks)->open()->live()->orderByRaw('due_date IS NULL')->orderBy('due_date')->get();
        $row = fn ($t) => ['id' => $t->id, 'title' => $t->title, 'project' => $t->project->name, 'due' => $t->due_date?->format('Y-m-d'), 'done' => $t->completed_at ? self::local($t->completed_at) : null, 'status' => config("teams.client_task_statuses.{$t->status}")];
        $solved = (clone $issues)->where('status', 'resolved')->whereBetween('resolved_at', [$a, $b])->orderByDesc('resolved_at')->get();
        $waiting = Approval::visibleTo($me)->open()->where('organization_id', $org->id)->when($project, fn ($q) => $q->where('project_id', $project->id))->get();
        $n = ['done' => $done->count(), 'going' => $open->whereNotIn('status', ['backlog', 'ready', 'client_review'])->count(), 'solved' => $solved->count(), 'requests_open' => (clone $issues)->open()->count(), 'waiting' => $waiting->count(),
            'done_before' => (clone $tasks)->where('status', 'completed')->whereBetween('completed_at', [$pa, $pb])->count()];

        return [
            'from' => $from, 'to' => $to, 'label' => self::label($from, $to), 'client' => $org->name, 'project' => $project?->name ?? self::only($me, $org), 'numbers' => $n,
            'trend' => self::trend($done, $from, $to),
            'projects' => $all->map(fn ($g, $name) => ['name' => (string) $name, 'done' => $g->where('status', 'completed')->count(), 'tasks' => $g->count()])->values()->all(),
            'done' => $done->take(100)->map($row)->all(),
            'going' => $open->whereNotIn('status', ['backlog', 'ready', 'client_review'])->take(40)->map($row)->values()->all(),
            'next' => $open->whereIn('status', ['ready'])->take(20)->map($row)->values()->all(),
            'solved' => $solved->take(40)->map(fn ($i) => ['title' => $i->title, 'done' => self::local($i->resolved_at)])->all(),
            'waiting' => $waiting->map(fn ($w) => ['title' => $w->title, 'since' => self::local($w->created_at)])->values()->all(),
        ];
    }

    /** The projects a report covers, named when someone can open only some of the client's. Null for all of them. */
    public static function only(User $me, Organization $org): ?string
    {
        $all = $org->projects()->whereNotIn('status', ['planning', 'archived']);
        $own = (clone $all)->visibleTo($me)->orderBy('name')->pluck('name');

        return $own->count() === $all->count() ? null : ($own->count() > 3 ? $own->count().' projects' : ($own->join(', ', ' and ') ?: 'No projects'));
    }

    /** "3 days", "5 hours". */
    public static function time(?int $hours): string
    {
        return match (true) {
            $hours === null => '–',
            $hours < 1 => 'under an hour',
            $hours < 48 => $hours.($hours === 1 ? ' hour' : ' hours'),
            default => round($hours / 24).' days',
        };
    }

    /* ---------- helpers ---------- */

    /** What someone has to do or decide, the most pressing first, each with who and since when. */
    private static function actions(Collection $open, Collection $asked): array
    {
        $on = fn (?string $d) => $d ? date('j M', strtotime($d)) : null;
        $rows = [];
        foreach ($open as $t) {
            $who = $t->isUnowned() ? null : $t->assignee->name;
            $due = $on($t->due_date?->format('Y-m-d'));
            [$rank, $what] = match (true) {
                $t->isOverdue() && $t->priority <= 1 => [0, "Overdue since $due"],
                $t->status === 'blocked' => [1, 'Blocked: '.mb_strtolower((string) config("teams.blocked_reasons.{$t->blocked_reason}"))],
                $t->isOverdue() => [3, "Overdue since $due"],
                ! $who && $t->status !== 'backlog' => [4, 'Nobody is working on it'.($due ? ", due $due" : '')],
                default => [null, null],
            };
            if ($rank !== null) {
                $rows[] = ['rank' => $rank, 'title' => $t->title, 'project' => $t->project->name, 'why' => $what, 'who' => $who, 'priority' => $t->priority];
            }
        }
        foreach ($asked as $x) {
            $rows[] = ['rank' => 2, 'title' => $x->title, 'project' => $x->task->project->name, 'why' => 'Asked on '.$on(self::local($x->created_at)).', not answered', 'who' => $x->organization?->name ?? 'The client', 'priority' => $x->task->priority];
        }

        return collect($rows)->sortBy([['rank', 'asc'], ['priority', 'asc']])->values()->all();
    }

    /** The one sentence to remember. */
    private static function headline(array $r): string
    {
        $n = $r['numbers'];
        $diff = $n['done'] - $n['done_before'];
        $first = $n['done'] ? "{$n['done']} ".($n['done'] === 1 ? 'task' : 'tasks').' finished, '.match (true) {
            ! $n['done_before'] => 'none in the period before', $diff === 0 => 'the same as the period before', $diff > 0 => "$diff more than the period before", default => abs($diff).' fewer than the period before',
        } : 'No tasks were finished in this period';
        $risk = count(array_filter($r['health'], fn ($p) => $p['level'] === 'risk'));

        return $first.'. '.match (true) {
            $risk > 0 => "$risk ".($risk === 1 ? 'project is' : 'projects are').' at risk.',
            $n['overdue'] > 0 => "{$n['overdue']} ".($n['overdue'] === 1 ? 'task is' : 'tasks are').' overdue.',
            default => 'Nothing is overdue.',
        };
    }

    /** The scorecard of both downloads: [name, now, before, change in words, better, worse or nothing, kind]. */
    public static function scorecard(array $r): array
    {
        $n = $r['numbers'];
        $rows = [];
        $add = function (string $name, $now, $before, int $good, string $kind = 'number') use (&$rows) {
            $diff = $now === null || $before === null ? null : round($now - $before, 1);
            $words = match (true) {
                $diff === null => '', $diff == 0 => 'No change',
                default => ($diff > 0 ? '+' : '−').($kind === 'time' ? self::time((int) abs($diff)) : abs($diff).($kind === 'percent' ? ' points' : '')),
            };
            $rows[] = ['name' => $name, 'now' => $now, 'before' => $before, 'change' => $words, 'tone' => $diff && $good ? ($diff * $good > 0 ? 'good' : 'bad') : '', 'kind' => $kind];
        };
        $add('Tasks finished', $n['done'], $n['done_before'], 1);
        $add('Finished on time', $n['on_time'], $n['on_time_before'], 1, 'percent');
        $add('Tasks added', $n['created'], $n['created_before'], 0);
        if ($n['hours'] || $n['hours_before']) {
            $add('Hours logged on finished tasks', $n['hours'], $n['hours_before'], 0);
        }
        $add('Client requests received', $n['requests_new'], $n['requests_new_before'], 0);
        $add('Client requests resolved', $n['requests_solved'], $n['requests_solved_before'], 1);
        $add('Average time to resolve a request', $n['solve_hours'], $n['solve_hours_before'], -1, 'time');
        $add('Average time a client takes to approve', $n['approval_hours'], $n['approval_hours_before'], -1, 'time');

        return $rows;
    }

    /** How the figures are counted, for the last page and the last sheet. */
    public static function notes(array $r): array
    {
        return [
            'Finished' => 'Tasks moved to Completed from '.$r['label'].', by the date they were completed.',
            'Period before' => 'The same number of days just before: '.$r['label_before'].'.',
            'On time' => 'Finished on or before the due date. Tasks without a due date are left out.',
            'Overdue, blocked, open' => 'As they were when this report was made, not on the last day of the period.',
            'Hours' => 'Hours people entered on the tasks finished in the period.',
            'Project health' => 'Starts at 100 and loses points for overdue, blocked and critical work. Below '.config('teams.health.risk_below').' is at risk, below '.config('teams.health.watch_below').' needs attention.',
        ];
    }

    private static function words(array $r): array
    {
        $n = $r['numbers'];
        $s = fn (int $c, string $one, ?string $many = null) => $c.' '.($c === 1 ? $one : ($many ?? $one.'s'));
        $well = [];
        $worry = [];
        if ($n['done']) {
            $diff = $n['done'] - $n['done_before'];
            $well[] = $s($n['done'], 'task').' finished'.($diff === 0 ? ', the same as the period before.' : ($diff > 0 ? ", $diff more than the period before." : ', '.abs($diff).' fewer than the period before.'));
        }
        if ($n['on_time'] !== null) {
            $n['on_time'] >= 80 ? $well[] = "{$n['on_time']}% of the dated work was on time." : $worry[] = "Only {$n['on_time']}% of the dated work was on time.";
        }
        if (count($r['projects']) > 1) {
            $well[] = "Most went into {$r['projects'][0]['name']} ({$r['projects'][0]['done']}).";
        }
        if ($n['requests_solved']) {
            $well[] = $s($n['requests_solved'], 'client request').' resolved, in '.self::time($n['solve_hours']).' on average.';
        }
        if ($n['overdue']) {
            $worst = $r['overdue'][0];
            $worry[] = $s($n['overdue'], 'task').' overdue. The oldest is "'.$worst['title'].'"'.($worst['person'] ? " with {$worst['person']}" : ', which nobody has').'.';
        }
        if ($n['blocked']) {
            $why = collect($r['blocked'])->countBy('why')->sortDesc();
            $worry[] = $s($n['blocked'], 'task').' blocked, mostly: '.mb_strtolower((string) $why->keys()->first()).'.';
        }
        if ($n['approvals_waiting']) {
            $worry[] = $s($n['approvals_waiting'], 'approval').' waiting for a client.';
        }

        return [
            'well' => $well ?: ['Nothing was finished in this period.'],
            'worry' => $worry ?: ['Nothing is overdue, blocked or waiting.'],
            'next' => $r['next'] ? [$s(count($r['next']), 'task is', 'tasks are').' due in the next 7 days.'] : ['Nothing is due in the next 7 days.'],
        ];
    }

    private static function bounds(string $from, string $to): array
    {
        $tz = config('teams.timezone');

        return [Carbon::parse($from, $tz)->startOfDay()->utc(), Carbon::parse($to, $tz)->endOfDay()->utc()];
    }

    private static function days(string $from, string $to): int
    {
        return (int) round((strtotime("$to UTC") - strtotime("$from UTC")) / 86400) + 1;
    }

    private static function shift(string $date, int $days): string
    {
        return gmdate('Y-m-d', strtotime("$date UTC") + $days * 86400);
    }

    private static function local(CarbonInterface $at): string
    {
        return $at->copy()->setTimezone(config('teams.timezone'))->toDateString();
    }

    private static function wasLate(Task $t): bool
    {
        return $t->due_date && self::local($t->completed_at) > $t->due_date->format('Y-m-d');
    }

    /** Percentage of finished tasks with a due date that met it. Null when none had one. */
    private static function onTime(Collection $done): ?int
    {
        $dated = $done->filter(fn ($t) => $t->due_date);

        return $dated->isEmpty() ? null : (int) round($dated->reject(fn ($t) => self::wasLate($t))->count() / $dated->count() * 100);
    }

    public static function label(string $from, string $to): string
    {
        $a = Carbon::parse($from);
        $b = Carbon::parse($to);

        return $from === $to ? $a->format('l j F Y') : $a->format($a->year === $b->year ? 'j M' : 'j M Y').' to '.$b->format('j M Y');
    }

    /** [[short label, number, long label]] by day, week or month, whichever keeps it readable. */
    private static function trend(Collection $done, string $from, string $to): array
    {
        $days = self::days($from, $to);
        if ($days < 2) {
            return [];
        }
        $unit = $days <= 14 ? 'day' : ($days <= 98 ? 'week' : 'month');
        $start = fn (Carbon $d) => match ($unit) { 'day' => $d->startOfDay(), 'week' => $d->startOfWeek(CarbonInterface::MONDAY), 'month' => $d->startOfMonth() };
        $count = $done->countBy(fn ($t) => $start(Carbon::parse(self::local($t->completed_at)))->toDateString());
        $rows = [];
        for ($d = $start(Carbon::parse($from)); $d->toDateString() <= $to && count($rows) < 36; $d->add(1, $unit)) {
            $rows[] = [$d->format($unit === 'month' ? 'M' : ($unit === 'day' ? 'D j' : 'j M')), $count[$d->toDateString()] ?? 0, ($unit === 'week' ? 'Week of ' : '').$d->format($unit === 'month' ? 'F Y' : 'j F')];
        }

        return $rows;
    }
}
