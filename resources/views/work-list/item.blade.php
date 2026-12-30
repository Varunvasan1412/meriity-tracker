@extends('layouts.app')
@section('title', $item->exists ? 'Edit checklist item' : 'New checklist item')
@section('content')
<div class="head"><div><p class="crumb"><a href="{{ route('work-list.checklists') }}">Master checklists</a></p><h1>{{ $item->exists ? 'Edit' : 'New' }} checklist item</h1></div></div>
<form method="post" action="{{ route('work-list.item.save', array_filter(['id' => $item->id])) }}" class="panel form">@csrf
    <x-field label="What has to be done" name="title"><input name="title" required maxlength="200" value="{{ old('title', $item->title) }}" autofocus></x-field>
    <div class="grid2">
        <x-field label="Phase" name="phase"><select name="phase"><x-options :list="config('teams.project_phases')" :value="old('phase', $item->phase)" /></select></x-field>
        <x-field label="For which projects" name="group_id"><select name="group_id"><x-options :list="$groups" :value="old('group_id', $item->group_id)" empty="Every client project" /></select></x-field>
        <x-field label="Type" name="type"><select name="type"><x-options :list="config('teams.project_types')" :value="old('type', $item->type)" empty="Both types" /></select></x-field>
    </div>
    <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('_token') ? old('is_active') : $item->is_active)><span><b>Use it in new projects</b><small>Untick to hide it. Projects that have it keep it.</small></span></label>
    <footer><a class="btn ghost" href="{{ route('work-list.checklists') }}">Cancel</a><button class="btn">Save</button></footer>
</form>
@endsection
