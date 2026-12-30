@extends('layouts.app')
@section('title', $task->exists ? 'Edit task' : 'New task in the master list')
@section('content')
<div class="head"><div><p class="crumb"><a href="{{ route('work-list', $task->type === 'recurring' ? [] : ['type' => $task->type]) }}">Master list</a></p><h1>{{ $task->exists ? 'Edit task' : 'New task' }}</h1></div></div>
<form method="post" action="{{ route('work-list.task.save', array_filter(['id' => $task->id])) }}" class="panel form" data-often>@csrf
    <fieldset class="picks"><legend>Type</legend>@foreach (config('teams.project_types') as $k => $l)<label><input type="radio" name="type" value="{{ $k }}" required @checked(old('type', $task->type) === $k)><span>{{ $l }}</span></label>@endforeach</fieldset>
    <x-field label="Sub-group" name="subgroup_id"><select name="subgroup_id" required><option value="">Choose one</option>@foreach ($groups as $g)@if ($g->subgroups->isNotEmpty())<optgroup label="{{ $g->name }}"><x-options :list="$g->subgroups->pluck('name', 'id')" :value="old('subgroup_id', $task->subgroup_id)" /></optgroup>@endif @endforeach</select></x-field>
    <x-field label="Task" name="title"><input name="title" required maxlength="200" value="{{ old('title', $task->title) }}"></x-field>
    <x-field label="What it includes" name="description" optional><textarea name="description" rows="3" maxlength="2000">{{ old('description', $task->description) }}</textarea></x-field>
    <div class="grid2">
        <x-field label="How often" name="frequency"><select name="frequency" required><optgroup label="Recurring" data-for="recurring"><x-options :list="collect(config('teams.frequencies'))->map(fn ($f) => $f['label'])" :value="old('frequency', $task->frequency ?? 'monthly')" /></optgroup><optgroup label="Non-recurring" data-for="non_recurring"><x-options :list="config('teams.one_off')" :value="old('frequency', $task->frequency ?? 'once')" /></optgroup></select></x-field>
        <x-field label="Days to finish it" name="due_days" hint="From the day the task is created. 0 is the same day." data-for="recurring"><input type="number" name="due_days" min="0" max="90" value="{{ old('due_days', $task->due_days) }}"></x-field>
        <x-field label="Category" name="category"><select name="category"><x-options :list="config('teams.categories')" :value="old('category', $task->category)" empty="None" /></select></x-field>
    </div>
    <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('_token') ? old('is_active') : $task->is_active)><span><b>Offer it in new projects</b><small>Untick to hide it. Projects that have it keep it.</small></span></label>
    <footer><a class="btn ghost" href="{{ route('work-list', $task->type === 'recurring' ? [] : ['type' => $task->type]) }}">Cancel</a><button class="btn">Save</button></footer>
</form>
@endsection
