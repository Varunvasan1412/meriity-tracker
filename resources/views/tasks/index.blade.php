@extends('layouts.app')
@section('title', 'Tasks')
@section('content')
@php($calendar = isset($month))
<div class="head"><h1>Tasks</h1>
    <nav class="tabs" aria-label="Task views"><a href="{{ route('tasks.index', $keep) }}" @unless ($calendar) aria-current="page" @endunless>List</a><a href="{{ route('tasks.index', ['view' => 'calendar'] + \Illuminate\Support\Arr::except($keep, 'due')) }}" @if ($calendar) aria-current="page" @endif>Calendar</a></nav></div>
<form class="filters" data-auto data-find>
    @if ($calendar)<input type="hidden" name="view" value="calendar"><input type="hidden" name="month" value="{{ $month->format('Y-m') }}">@endif
    <x-search :value="$f['q'] ?? ''" label="Search task name or number" />
    <select name="assignee" aria-label="Assignee"><option value="">Anyone</option><option value="me" @selected(($f['assignee'] ?? '') === 'me')>Me</option><option value="none" @selected(($f['assignee'] ?? '') === 'none')>Unassigned</option><x-options :list="$people->pluck('name', 'id')" :value="$f['assignee'] ?? ''" /></select>
    <x-service-filter :value="$f['service'] ?? null" />
    <select name="project" aria-label="Project"><x-options :list="$projects->pluck('name', 'id')" :value="$f['project'] ?? ''" empty="Any project" /></select>
    <select name="priority" aria-label="Priority"><x-options :list="config('teams.priorities')" :value="$f['priority'] ?? ''" empty="Any priority" /></select>
    <select name="status" aria-label="Status"><option value="open" @selected($f['status'] === 'open')>Open</option><option value="waiting" @selected($f['status'] === 'waiting')>Waiting for a client</option><x-options :list="config('teams.task_statuses')" :value="$f['status']" /><option value="all" @selected($f['status'] === 'all')>All</option></select>
    @unless ($calendar)<select name="due" aria-label="Due date"><x-options :list="['late' => 'Overdue', 'today' => 'Due today', 'week' => 'Next 7 days', 'none' => 'No date']" :value="$f['due'] ?? ''" empty="Any date" /></select>@endunless
    <button class="btn ghost sm">Apply</button>
    @if ($keep)<a href="{{ route('tasks.index', $calendar ? ['view' => 'calendar', 'month' => $month->format('Y-m')] : []) }}">Clear</a>@endif
</form>
@if ($calendar)
@include('tasks.calendar')
@else
<section class="panel">@if ($tasks->isEmpty())<p class="empty">No tasks match.</p>@else<ul class="tlist">@foreach ($tasks as $t)<x-task-row :task="$t" />@endforeach</ul>@endif</section>
{{ $tasks->links('partials.pages') }}
@endif
@endsection
