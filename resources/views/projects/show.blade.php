@extends('layouts.app', ['currentProject' => $project->id])
@section('title', $project->name)
@section('content')
@php([$level, $label, $why, $score, $parts] = $project->health())
@php($user = auth()->user())
<div class="head">
    <div><p class="crumb"><a href="{{ route('projects.index') }}">Projects</a> / @if ($project->organization)<a href="{{ route('clients.show', $project->organization_id) }}">{{ $project->organization->name }}</a>@else Internal @endif</p>
        <h1>{{ $project->name }}</h1><p class="hint">{{ config("teams.project_types.{$project->type}") }} · {{ implode(', ', $project->serviceLabels()) }}</p></div>
    @if ($user->allows('manage'))<a class="btn ghost" href="{{ route('projects.edit', $project->id) }}">Edit project</a>@endif
</div>
<div data-live="summary">
<div class="facts">
    <div class="h-line"><x-ring :value="$score ?? 0" :level="$level" size="64" :text="$score ?? '–'" :label="$score === null ? $label : $label.', health '.$score.' of 100'" /><div class="health h-{{ $level }}"><b>{{ $label }}</b>@if (count($parts) > 1)<button type="button" class="link" data-open="why">See why</button>@else<small>{{ $why }}</small>@endif</div></div>
    <div class="prog"><progress max="100" value="{{ $project->progress() }}" aria-label="Progress"></progress><small>{{ $project->progress() }}% · {{ $project->done_count }} of {{ $project->tasks_count }} tasks done</small></div>
    <div><b>{{ config("teams.project_statuses.{$project->status}") }}</b><small>{{ $project->due_date ? 'Due '.$project->due_date->format('j M Y') : 'No due date' }}</small></div>
    <div><b>{{ $project->manager?->name ?? 'No manager' }}</b><small>Project manager</small></div>
    <div class="stack-av">@foreach ($project->members->take(8) as $m)<x-avatar :user="$m" />@endforeach @if ($project->members->count() > 8)<small>+{{ $project->members->count() - 8 }}</small>@endif</div>
</div>
@if (count($parts) > 1)
<dialog id="why" class="dlg" aria-labelledby="why-h"><header><h2 id="why-h">Why {{ $score }} of 100</h2><button type="button" class="x" data-close aria-label="Close"><x-icon name="close" /></button></header>
    <ul class="points">@foreach ($parts as $reason => $points)<li><span>{{ $reason }}</span><b class="hot">−{{ $points }}</b></li>@endforeach</ul><p class="hint">Every project starts at 100 and loses points for these.</p></dialog>
@endif
</div>
@php($now = $checks->get($project->phase, collect()))
<ol class="phases" aria-label="Phases">@foreach (config('teams.project_phases') as $k => $l)<li @class(['past' => $loop->index < $project->phaseNumber(), 'here' => $k === $project->phase]) @if ($k === $project->phase) aria-current="step" @endif><a href="{{ route('projects.show', ['id' => $project->id, 'tab' => 'checklist']) }}#{{ $k }}">@if ($loop->index < $project->phaseNumber())<x-icon name="check" size="16" />@endif{{ $l }}@if ($k === $project->phase && $now->isNotEmpty()) <small>{{ $now->whereNotNull('done_at')->count() }} of {{ $now->count() }}</small>@endif</a></li>@endforeach</ol>
<div class="views">
<nav class="tabs" aria-label="Project views">
    @foreach (['board' => 'Board', 'checklist' => 'Checklist', 'list' => 'List', 'timeline' => 'Timeline'] + ($project->type === 'recurring' || $repeats ? ['recurring' => 'Recurring'] : []) + [ 'issues' => 'Requests', 'activity' => 'Activity'] as $k => $l)
        <a href="{{ route('projects.show', ['id' => $project->id] + ($k === 'board' ? [] : ['tab' => $k]) + array_filter(['service' => $service])) }}" @if ($tab === $k) aria-current="page" @endif>{{ $l }}</a>
    @endforeach
</nav>
@if (count($project->services) > 1 && in_array($tab, ['board', 'list', 'timeline'], true))
<form class="filters" data-auto>@if ($tab !== 'board')<input type="hidden" name="tab" value="{{ $tab }}">@endif<x-service-filter :value="$service" :project="$project" /><button class="btn ghost sm">Apply</button></form>
@endif
@if ($project->description)<details class="about"><summary>About this project</summary><div class="prose">@text($project->description)</div></details>@endif
</div>
@if ($waiting && in_array($tab, ['board', 'list'], true))<p class="flash">{{ $waiting }} recurring {{ Str::plural('task', $waiting) }} will start {{ $project->phase === 'active' ? 'when this project is running again' : 'when this project moves to Active' }}. <a href="{{ route('projects.show', ['id' => $project->id, 'tab' => 'recurring']) }}">See them</a></p>@endif
@if ($tab === 'board')
    <div class="board" data-board>
        @foreach ($columns as $status => $tasks)
            <section class="col" data-status="{{ $status }}" aria-label="{{ config("teams.task_statuses.$status") }}">
                <header><x-status :value="$status" /><span class="count" data-count data-live="count-{{ $status }}">{{ $status === 'completed' ? $doneCount : $tasks->count() }}</span></header>
                <ol data-list>@foreach ($tasks as $t)
                        <x-board-card :task="$t" :project="$project" :service="$service" />
                    @endforeach</ol><p class="col-empty">Nothing here</p>
                @if ($status === 'completed' && $doneCount > $tasks->count())<p class="more"><a href="{{ route('tasks.index', ['project' => $project->id, 'status' => 'completed'] + array_filter(['service' => $service])) }}">See all {{ $doneCount }}</a></p>@endif
                @if (in_array($status, config('teams.quick_add'), true))
                <button type="button" class="add" data-add><x-icon name="plus" size="16" />Add a task</button>
                <form class="adder" data-adder data-url="{{ route('tasks.store') }}" hidden>
                    <textarea name="title" rows="2" maxlength="200" required placeholder="What needs to be done?" aria-label="New task in {{ config("teams.task_statuses.$status") }}"></textarea>
                    <input type="hidden" name="project_id" value="{{ $project->id }}"><input type="hidden" name="status" value="{{ $status }}">
                    @if ($service)<input type="hidden" name="service" value="{{ $service }}"><input type="hidden" name="filtered" value="1">
                    @elseif (count($project->services) > 1)<select name="service" aria-label="Group">@foreach ($project->serviceLabels() as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>@endif
                    <div><button class="btn sm">Add</button><button type="button" class="x" data-add-close aria-label="Cancel"><x-icon name="close" /></button></div>
                </form>
                @endif
            </section>
        @endforeach
    </div>
    <p class="sr" role="status" data-added></p>
    <dialog id="block" class="dlg" aria-labelledby="block-h"><form method="dialog">
        <header><h2 id="block-h">What's blocking it?</h2><button value="" class="x" aria-label="Cancel"><x-icon name="close" /></button></header>
        <x-field label="Reason" name="reason"><select name="reason"><x-options :list="config('teams.blocked_reasons')" /></select></x-field>
        <x-field label="What is needed to unblock it" name="note" optional><input name="note" maxlength="400"></x-field>
        <footer><button value="" class="btn ghost">Cancel</button><button value="ok" class="btn">Mark blocked</button></footer>
    </form></dialog>
@elseif ($tab === 'checklist')
    @include('projects.checklist')
@elseif ($tab === 'list')
    <section class="panel">
        @php($all = $columns->flatten(1))
        @if ($all->isEmpty())<p class="empty">No tasks yet. Use New task to add the first one.</p>@endif
        @foreach ($columns as $status => $tasks)@if ($tasks->isNotEmpty())<h3>{{ config("teams.task_statuses.$status") }} <span class="count">{{ $tasks->count() }}</span></h3><ul class="tlist">@foreach ($tasks as $t)<x-task-row :task="$t" :project="false" />@endforeach</ul>@endif @endforeach
    </section>
@elseif ($tab === 'timeline')
    @include('projects.timeline')
@elseif ($tab === 'recurring')
    @include('projects.recurring')
@elseif ($tab === 'issues')
    <section class="panel">
        <header><h2>Requests</h2>@if ($project->organization_id)<a href="{{ route('issues.create', ['project' => $project->id]) }}">Log a request</a>@endif</header>
        @if ($issues->isEmpty())<p class="empty">{{ $project->organization_id ? 'No requests for this project.' : 'Internal projects have no client requests.' }}</p>@else<ul class="tlist">@foreach ($issues as $i)<x-issue-row :issue="$i" :client="false" />@endforeach</ul>@endif
    </section>
    {{ $issues->links('partials.pages') }}
@else
    <section class="panel">@if ($events->isEmpty())<p class="empty">Nothing has happened yet.</p>@else<x-history :events="$events" where />@endif</section>
    {{ $events->links('partials.pages') }}
@endif
@endsection
