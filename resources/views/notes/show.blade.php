@extends('layouts.app')
@section('title', 'Clear your head')
@php($hands = auth()->user()->allows('assign'))
@section('content')
<div class="head"><div><h1>Clear your head</h1><p class="lead">{{ $drafts ? 'Check each task, then create them. Nothing is saved until you do.' : 'Write one line for each task, or paste meeting notes. You check them before anything is created. For a single task, New task is quicker.' }}</p></div></div>
@if ($errors->any())<div class="flash error" role="alert">{{ $errors->first() }}</div>@endif
@if ($drafts !== null)
    @if (! $drafts)
        <section class="panel"><p class="empty">We couldn't find anything to do in that. Try one line for each task.</p></section>
    @elseif ($projects->isEmpty())
        <section class="panel"><p class="empty">Tasks live in a project, and you're not in one yet. Ask your manager to add you to one.</p></section>
    @else
    <form method="post" action="{{ route('notes.store') }}">@csrf<input type="hidden" name="text" value="{{ $text }}">
        <section class="panel">
            <header><h2>{{ count($drafts) }} {{ Str::plural('task', count($drafts)) }} found</h2><small>{{ $byAi ? 'Read by Claude. ' : '' }}{{ $hands ? 'Untick any you don\'t want.' : 'They will be your own tasks. Untick any you don\'t want.' }}</small></header>
            <ul class="drafts">@foreach ($drafts as $i => $d)
                <li>
                    <label class="keep"><input type="checkbox" name="tasks[{{ $i }}][on]" value="1" checked><span class="sr">Create this task</span></label>
                    <div class="df"><input class="dt" name="tasks[{{ $i }}][title]" value="{{ $d['title'] }}" maxlength="200" aria-label="Task">
                    <select name="tasks[{{ $i }}][project_id]" aria-label="Project" required><x-options :list="$projects->pluck('name', 'id')" :value="$d['project_id']" empty="Choose a project" /></select>
                    @if ($hands)<select name="tasks[{{ $i }}][assignee_id]" aria-label="Assign to"><x-options :list="$people->pluck('name', 'id')" :value="$d['assignee_id']" empty="Nobody yet" /></select>@endif
                    <select name="tasks[{{ $i }}][priority]" aria-label="Priority"><x-options :list="config('teams.priorities')" :value="$d['priority']" /></select>
                    <input type="date" min="2000-01-01" max="2099-12-31" name="tasks[{{ $i }}][due_date]" value="{{ $d['due_date'] }}" aria-label="Due date">
                    <x-service-pick :projects="$projects" :name="'tasks['.$i.'][service]'" :value="$d['service'] ?? null" aria-label="Service" hidden /></div>
                    <input type="hidden" name="tasks[{{ $i }}][estimate_hours]" value="{{ $d['estimate_hours'] }}"><input type="hidden" name="tasks[{{ $i }}][description]" value="{{ $d['description'] }}">
                    <input type="hidden" name="tasks[{{ $i }}][unknown_project]" value="{{ $d['unknown_project'] }}"><input type="hidden" name="tasks[{{ $i }}][named]" value="{{ $d['named'] }}">
                    @if ($d['unknown_project'] && ! $d['project_id'])<p class="hint ask">"{{ $d['unknown_project'] }}" isn't in your list of projects. Choose one of yours, or untick this task.</p>@endif
                    @if ($d['named'] && ! $hands && $d['named'] !== auth()->user()->name)<p class="hint ask">This will be added to you, not {{ $d['named'] }}. To give it to them, ask your team lead or manager.</p>
                    @elseif ($d['named'] && $hands && ! $d['assignee_id'])<p class="hint ask">We couldn't find "{{ $d['named'] }}" on your team. Choose who does it.</p>@endif
                    @if ($d['description'])<p class="hint">{{ $d['description'] }}</p>@endif
                </li>
            @endforeach</ul>
            <div class="pad"><button class="btn">Create these tasks</button></div>
        </section>
    </form>
    @endif
@endif
@if ($drafts)<details class="again"><summary class="btn ghost">Edit my list</summary>@endif
<form method="post" action="{{ route('notes.read') }}" data-turbo="false" class="split">@csrf
    <div class="panel form">
    <x-field label="Your list" name="text" :hint="$aiOn ? 'Your list is sent to Claude, made by Anthropic, to be read.' : ($hands ? 'For example: Asha to fix the menu by Friday, urgent.' : 'For example: Fix the menu by Friday, urgent.')"><textarea name="text" rows="9" required maxlength="12000">{{ $text }}</textarea></x-field>
    <p class="how"><button type="button" class="link" data-open="how">How to write this</button></p>
    </div>
    <aside><section class="panel form">
    <x-field label="Project for lines that don't name one" name="project_id" optional><select name="project_id"><x-options :list="$projects->pluck('name', 'id')" :value="$projectId" empty="I'll choose for each task" /></select></x-field>
    </section>
    <footer><button @class(['btn', 'ghost' => $drafts])>{{ $drafts ? 'Find the tasks again' : 'Find the tasks' }}</button></footer></aside>
</form>
@if ($drafts)<p class="hint">Finding them again replaces the tasks above, with any changes you made to them.</p></details>@endif
<x-notes-help />
@endsection
