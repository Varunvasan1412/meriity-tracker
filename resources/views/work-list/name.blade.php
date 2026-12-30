@extends('layouts.app')
@section('title', ($item->exists ? 'Edit ' : 'New ').$kind)
@section('content')
@php($q = request('type') === 'non_recurring' ? ['type' => 'non_recurring'] : [])
<div class="head"><div><p class="crumb"><a href="{{ route('work-list', $q) }}">Master list</a></p><h1>{{ $item->exists ? 'Edit' : 'New' }} {{ $kind }}</h1></div></div>
<form method="post" action="{{ route('work-list.name.save', array_filter(['kind' => $kind, 'id' => $item->id]) + $q) }}" class="panel form">@csrf
    <x-field label="Name" name="name"><input name="name" required maxlength="80" value="{{ old('name', $item->name) }}" autofocus></x-field>
    @if ($kind === 'group')<x-field label="Usual category of its tasks" name="category"><select name="category"><x-options :list="config('teams.categories')" :value="old('category', $item->category)" empty="None" /></select></x-field>
    @elseif ($item->exists)<p class="hint">In {{ $groups[$item->group_id] }}.</p>
    @else<x-field label="Group" name="group_id"><select name="group_id" required><x-options :list="$groups" :value="old('group_id', $item->group_id)" empty="Choose one" /></select></x-field>@endif
    <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('_token') ? old('is_active') : $item->is_active)><span><b>Offer it in new projects</b><small>Untick to hide it. Projects that use it keep it.</small></span></label>
    @if ($kind === 'sub-group')<p class="hint">A sub-group shows in the project form once it has a task.</p>@endif
    <footer><a class="btn ghost" href="{{ route('work-list', $q) }}">Cancel</a><button class="btn">Save</button></footer>
</form>
@endsection
