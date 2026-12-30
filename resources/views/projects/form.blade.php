@extends('layouts.app')
@section('title', $project->exists ? 'Edit project' : 'New project')
@section('content')
@php($memberIds = array_map('strval', (array) old('members', $project->exists ? $project->members->pluck('id')->all() : [])))
@php($again = old('_token') !== null)
@php($services = (array) ($again ? old('services', []) : ($project->services ?? [])))
@php($subs = array_map('intval', (array) ($again ? old('subgroups', []) : ($project->subgroups ?? []))))
@php($ticked = $again ? array_map('intval', (array) old('templates', [])) : null)
<div class="head"><h1>{{ $project->exists ? 'Edit project' : 'New project' }}</h1></div>
<form method="post" action="{{ $project->exists ? route('projects.update', $project->id) : route('projects.store') }}" class="split" data-picker>
    @csrf @if ($project->exists) @method('put') @endif
    <div class="panel form">
    <x-field label="Project name" name="name"><input name="name" value="{{ old('name', $project->name) }}" required maxlength="160" @unless ($project->exists) autofocus @endunless></x-field>
    <fieldset class="picks"><legend>Type</legend>
        @foreach (config('teams.project_types') as $k => $l)<label><input type="radio" name="type" value="{{ $k }}" required @checked(old('type', $project->type) === $k)><span>{{ $l }}</span></label>@endforeach
        <p class="hint">Recurring work comes back daily, weekly or monthly. Non-recurring work is done once or when needed.</p>
        @error('type')<span class="err" role="alert">{{ $message }}</span>@enderror
    </fieldset>
    <fieldset class="picks"><legend>Groups</legend><p class="hint" data-first hidden>Choose the type first.</p>
        @foreach ($groups as $g)<label data-types="{{ implode(' ', $g->types) }}"><input type="checkbox" name="services[]" value="{{ $g->slug }}" @checked(in_array($g->slug, $services, true))><span>{{ $g->name }}</span></label>@endforeach
        @if ($project->exists)<p class="hint">If you take a group off, its tasks move to one that stays.</p>@endif
        @error('services')<span class="err" role="alert">{{ $message }}</span>@enderror
    </fieldset>
    @foreach ($groups as $g)@if ($g->subgroups->isNotEmpty())
    <fieldset class="picks" data-subs="{{ $g->slug }}"><legend>{{ $g->name }}: sub-groups</legend>
        @foreach ($g->subgroups as $sub)<label data-types="{{ implode(' ', $sub->types) }}"><input type="checkbox" name="subgroups[]" value="{{ $sub->id }}" @checked(in_array($sub->id, $subs))><span>{{ $sub->name }}</span></label>@endforeach
    </fieldset>
    @endif @endforeach
    @error('subgroups')<p class="err picks" role="alert">{{ $message }}</p>@enderror
    <fieldset class="picks work-pick" data-tasks><legend>Tasks <span class="count" data-chosen></span></legend>
        <p class="hint">Untick anything this project doesn't need. {{ $project->exists ? 'What is already in the project stays, even if you take its sub-group off.' : 'Nobody is assigned yet.' }}</p>
        @foreach ($groups as $g)@foreach ($g->subgroups as $sub)<div data-sub="{{ $sub->id }}"><h3>{{ $g->name }}: {{ $sub->name }}</h3>
            @foreach ($sub->templates as $t)@php($in = in_array($t->id, $has))<label class="check" data-type="{{ $t->type }}"><input type="checkbox" @unless ($in) name="templates[]" @endunless value="{{ $t->id }}" @checked($in || ($ticked === null ? ! in_array($sub->id, $project->subgroups ?? []) : in_array($t->id, $ticked))) @disabled($in)><span><b>{{ $t->title }} <em class="often">{{ $in ? 'Already in this project' : $t->often() }}</em></b>@if ($t->description)<small>{{ $t->description }}</small>@endif</span></label>@endforeach
        </div>@endforeach @endforeach
        <p class="hint" data-none hidden>Choose a sub-group to see its tasks.</p>
    </fieldset>
    <x-field label="Description" name="description" optional><textarea name="description" rows="6" maxlength="10000">{{ old('description', $project->description) }}</textarea></x-field>
    </div>
    <aside><section class="panel form"><h2>Who and when</h2>
        <x-field label="Client" name="organization_id"><select name="organization_id"><x-options :list="$clients->pluck('name', 'id')" :value="old('organization_id', $project->organization_id)" empty="Internal (no client)" /></select></x-field>
        <x-field label="Project manager" name="manager_id"><select name="manager_id"><x-options :list="$people->pluck('name', 'id')" :value="old('manager_id', $project->manager_id)" empty="Nobody yet" /></select></x-field>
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
