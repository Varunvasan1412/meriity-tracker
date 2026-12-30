@extends('layouts.app')
@section('title', $project->exists ? 'Edit project' : 'New project')
@section('content')
@php($memberIds = array_map('strval', (array) old('members', $project->exists ? $project->members->pluck('id')->all() : [])))
<div class="head"><h1>{{ $project->exists ? 'Edit project' : 'New project' }}</h1></div>
<form method="post" action="{{ $project->exists ? route('projects.update', $project->id) : route('projects.store') }}" class="split">
    @csrf @if ($project->exists) @method('put') @endif
    <div class="panel form">
    <x-field label="Project name" name="name"><input name="name" value="{{ old('name', $project->name) }}" required maxlength="160" @unless ($project->exists) autofocus @endunless></x-field>
    <fieldset class="picks" data-services><legend>Services</legend><p class="hint">Choose every service this project covers. Each task belongs to one of them.{{ $project->exists ? ' If you take one off, its tasks move to one that stays.' : '' }}</p>
        @foreach (config('teams.services') as $k => $s)<label><input type="checkbox" name="services[]" value="{{ $k }}" @checked(in_array($k, (array) old('services', old('_token') ? [] : ($project->services ?? [])), true))><span>{{ $s['label'] }}</span></label>@endforeach
        @error('services')<span class="err" role="alert">{{ $message }}</span>@enderror
    </fieldset>
    @unless ($project->exists)
        <label class="check"><input type="checkbox" name="starter_tasks" value="1" @checked(old('_token') ? old('starter_tasks') : true)><span><b>Add the standard tasks for these services</b><small>They go in the backlog, unassigned, for you to edit.</small></span></label>
        @foreach (config('teams.services') as $k => $s)<p class="hint starter" data-starter="{{ $k }}" hidden><b>{{ $s['label'] }}:</b> {{ $s['tasks'] ? collect($s['tasks'])->pluck(0)->implode(', ') : 'no standard tasks' }}</p>@endforeach
    @endunless
    <x-field label="Description" name="description" optional><textarea name="description" rows="6" maxlength="10000">{{ old('description', $project->description) }}</textarea></x-field>
    </div>
    <aside><section class="panel form"><h2>Who and when</h2>
        <x-field label="Client" name="organization_id"><select name="organization_id"><x-options :list="$clients->pluck('name', 'id')" :value="old('organization_id', $project->organization_id)" empty="Internal (no client)" /></select></x-field>
        <x-field label="Project manager" name="manager_id"><select name="manager_id"><x-options :list="$people->pluck('name', 'id')" :value="old('manager_id', $project->manager_id)" empty="Nobody yet" /></select></x-field>
        <x-field label="Status" name="status"><select name="status" required><x-options :list="config('teams.project_statuses')" :value="old('status', $project->status)" /></select></x-field>
        <div class="pair">
        <x-field label="Start date" name="start_date" optional><input type="date" min="2000-01-01" max="2099-12-31" name="start_date" value="{{ old('start_date', $project->start_date?->format('Y-m-d')) }}"></x-field>
        <x-field label="Due date" name="due_date" optional><input type="date" min="2000-01-01" max="2099-12-31" name="due_date" value="{{ old('due_date', $project->due_date?->format('Y-m-d')) }}"></x-field>
        </div>
    <fieldset class="picks"><legend>Members</legend><p class="hint">Members see everything in the project. The manager, and anyone given a task, is added automatically. Owners and admins see every project.</p>
        @foreach ($people as $p)<label><input type="checkbox" name="members[]" value="{{ $p->id }}" @checked(in_array((string) $p->id, $memberIds, true))><span>{{ $p->name }}</span></label>@endforeach
        @error('members')<span class="err" role="alert">{{ $message }}</span>@enderror
    </fieldset>
    </section>
    <footer><a class="btn ghost" href="{{ $project->exists ? route('projects.show', $project->id) : route('projects.index') }}">Cancel</a><button class="btn">{{ $project->exists ? 'Save project' : 'Create project' }}</button></footer></aside>
</form>
@endsection
