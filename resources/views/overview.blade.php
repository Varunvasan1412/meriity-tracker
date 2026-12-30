@extends('layouts.app')
@section('title', 'Overview')
@section('content')
@php($me = auth()->user())
@php($now = \App\Support\Dates::now())
@php($in = array_filter(['service' => $service]))
@php($groups = array_values(array_filter([
    ['new', 'Requests to decide', 'issue', route('issues.index', ['status' => 'waiting'] + $in)], ['unowned', 'Unowned requests', 'issue', route('issues.index', ['status' => 'unowned'] + $in)], ['overdue', 'Overdue', 'task', route('tasks.index', ['due' => 'late'] + $in)],
    ['waiting', 'Waiting for a client', 'task', route('tasks.index', ['status' => 'waiting'] + $in)], ['blocked', 'Blocked', 'task', route('tasks.index', ['status' => 'blocked'] + $in)], ['unassigned', 'Nobody owns it', 'task', route('tasks.index', ['assignee' => 'none'] + $in)],
], fn ($g) => $attention[$g[0]]->isNotEmpty())))
@php($needs = collect($groups)->sum(fn ($g) => $attention[$g[0]]->count()))
<form class="filters" data-auto><x-service-filter :value="$service" /><button class="btn ghost sm">Apply</button></form>
<div class="bento" data-live="page">
    <section class="panel lit w5">
        <div class="row"><h1><span class="sr">Overview, </span>{{ $now->format('M j') }}</h1>
            @if ($stats['health'] !== null)<div class="ring-b"><x-ring :value="$stats['health']" size="84" :label="'Average project health '.$stats['health'].' of 100'" /><small aria-hidden="true">project health</small></div>@endif</div>
        <x-clocks />
        <p class="say">Good {{ $now->hour < 12 ? 'morning' : ($now->hour < 17 ? 'afternoon' : 'evening') }}, {{ Str::before($me->name, ' ') }}. {{ $needs ? $needs.' '.($needs === 1 ? 'thing needs' : 'things need').' a decision.' : 'Nothing is overdue, blocked or waiting.' }}</p>
        <ol class="week" aria-label="This week">
            @foreach ($week as [$date, $due])
                <li @class(['today' => $date->isSameDay($now), 'past' => $date->lt($now->copy()->startOfDay())]) title="{{ $date->format('l j F') }}: {{ $due }} due"><small>{{ $date->format('D') }}</small><b>{{ $date->format('j') }}</b><span class="dots" role="img" aria-label="{{ $due }} due">@for ($i = 0; $i < min($due, 5); $i++)<i></i>@endfor</span></li>
            @endforeach
        </ol>
    </section>
    <section class="panel w3">
        <header><h2>Right now</h2></header>
        <div class="nums">
            <a href="{{ route('tasks.index', ['due' => 'late'] + $in) }}" @class(['hot' => $stats['overdue']])><span class="fig">{{ $stats['overdue'] }}</span><small>overdue</small></a>
            <a href="{{ route('tasks.index', ['priority' => 0] + $in) }}" @class(['hot' => $stats['critical']])><span class="fig">{{ $stats['critical'] }}</span><small>critical {{ Str::plural('task', $stats['critical']) }}</small></a>
            <a href="{{ route('tasks.index', ['status' => 'waiting'] + $in) }}"><span class="fig">{{ $stats['waiting'] }}</span><small>waiting for clients</small></a>
            <a href="{{ route('projects.index', $in) }}"><span class="fig">{{ $stats['active'] }}</span><small>active projects</small></a>
        </div>
        @if ($stats['critical_requests'])<p class="more"><a class="hot" href="{{ route('issues.index', ['severity' => 0] + $in) }}">{{ $stats['critical_requests'] }} critical client {{ Str::plural('request', $stats['critical_requests']) }}</a></p>@endif
    </section>
    <section class="panel w4">
        <header><h2>Tasks finished</h2><small>each week</small></header>
        <div class="pad"><x-bars :rows="$weeks" label="Tasks finished each week" /></div>
    </section>

    <section class="panel w7" data-tabset>
        <header><h2>Needs a decision</h2></header>
        @if (! $groups)
            <p class="empty">{{ $projects->isEmpty() && ! $service ? 'Nothing here yet. Create a project to get started.' : 'Nothing is overdue, blocked or waiting.' }}</p>
            @if ($projects->isEmpty() && ! $service && $me->allows('manage'))<p class="pad"><a class="btn" href="{{ route('projects.create') }}">New project</a></p>@endif
        @endif
        @if (count($groups) > 1)
            <div data-tab="All" data-n="{{ $needs }}" hidden>
                <ul class="tlist slim">@php($left = 8) @foreach ($groups as [$key, $title, $kind])@foreach ($attention[$key]->take(max(0, $left)) as $x) @php($left--)
                    @if ($kind === 'issue')<x-issue-row :issue="$x" :why="$key === 'new' ? 'Waiting for a decision' : 'Nobody owns it'" />@else<x-task-row :task="$x" :why="$title" />@endif
                @endforeach @endforeach</ul>
                @if ($needs > 8)<p class="more mute">The rest are under the headings above.</p>@endif
            </div>
        @endif
        @foreach ($groups as [$key, $title, $kind, $all])
            <div data-tab="{{ $title }}" data-n="{{ $attention[$key]->count() }}">
                <h3>{{ $title }} <span class="count">{{ $attention[$key]->count() }}</span></h3>
                <ul class="tlist slim">
                    @foreach ($attention[$key]->take(6) as $x)
                        @if ($kind === 'issue')<x-issue-row :issue="$x" />@else<x-task-row :task="$x" :why="$x->status === 'blocked' ? config('teams.blocked_reasons.'.$x->blocked_reason) : null" />@endif
                    @endforeach
                </ul>
                @if ($attention[$key]->count() > 6)<p class="more"><a href="{{ $all }}">{{ ['blocked' => 'See every blocked task', 'unassigned' => 'See every task nobody has'][$key] ?? 'See all '.$attention[$key]->count() }}</a></p>@endif
            </div>
        @endforeach
        @if ($attention['quiet']->isNotEmpty())
            <p class="more mute">No task has changed for a week in @foreach ($attention['quiet'] as $p)<a href="{{ route('projects.show', $p->id) }}">{{ $p->name }}</a>{{ $loop->last ? '.' : ', ' }}@endforeach</p>
        @endif
    </section>
    <section class="panel w5">
        <header><h2>Project health</h2><a href="{{ route('projects.index', $in) }}">All projects</a></header>
        @if ($projects->isEmpty())<p class="empty">No open projects.</p>@else<ul>@foreach ($projects->take(8) as $p)
            @php([$level, $label, $why, $score] = $p->healthInfo->all())
            <li class="proj"><x-ring :value="$score ?? 0" :level="$level" :text="$score ?? '–'" :label="$score === null ? $label : $label.', health '.$score.' of 100'" />
                <div class="trow-main"><a href="{{ route('projects.show', $p->id) }}">{{ $p->name }}</a><small>{{ $level === 'good' || $level === 'idle' ? $label : $why }}</small></div>
                <div class="prog"><progress max="100" value="{{ $p->progress() }}" aria-label="Progress"></progress><small>{{ $p->done_count }} of {{ $p->tasks_count }} done</small></div></li>
        @endforeach</ul>@endif
    </section>

    <section class="panel w8">
        <header><h2>The week ahead</h2><small>Drag a task to another day.</small></header>
        <x-lanes :tasks="$upcoming" :filters="$in" people />
    </section>
    <section class="panel w4">
        <header><h2>Who has room</h2><a href="{{ route('workload', $in) }}">Workload</a></header>
        @foreach ($people as $r)
            <a class="load" href="{{ route('tasks.index', ['assignee' => $r['user']->id]) }}"><x-avatar :user="$r['user']" name /><x-meter :value="$r['load']['percent']" :level="$r['load']['level'] === 'good' ? null : $r['load']['level']" :label="$r['load']['hours'].' of '.$r['load']['capacity'].' hours booked'" /><span @class(['fig', 'hot' => $r['load']['level'] === 'risk'])>{{ min($r['load']['percent'], 999) }}%</span></a>
        @endforeach
    </section>
</div>
@endsection
