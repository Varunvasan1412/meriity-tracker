@extends('layouts.app')
@section('title', 'Master list')
@section('content')
@include('work-list.tabs')
@php($q = $type === 'recurring' ? [] : ['type' => $type])
<form class="filters" data-auto>@if ($q)<input type="hidden" name="type" value="{{ $type }}">@endif<select name="group" aria-label="Group"><x-options :list="$all->pluck('name', 'slug')" :value="request('group')" empty="Every group" /></select><button class="btn ghost sm">Apply</button>
    <a class="btn ghost sm keep" href="{{ route('work-list.name.new', ['kind' => 'group'] + $q) }}">New group</a></form>
@foreach ($groups as $g)
<section class="panel" id="{{ $g->slug }}">
    <header><h2>{{ $g->name }}@unless ($g->is_active)<span class="tag plain">Hidden</span>@endunless</h2>
        <span class="end acts"><a href="{{ route('work-list.name', ['kind' => 'group', 'id' => $g->id] + $q) }}">Edit group</a><a href="{{ route('work-list.name.new', ['kind' => 'sub-group', 'group' => $g->id] + $q) }}">New sub-group</a></span></header>
    @if ($g->subgroups->isEmpty())<p class="empty">No standard tasks. A project can still use this group.</p>@endif
    @foreach ($g->subgroups as $s)
    <h3 class="sub-h">{{ $s->name }}@unless ($s->is_active)<span class="tag plain">Hidden</span>@endunless <a href="{{ route('work-list.name', ['kind' => 'sub-group', 'id' => $s->id] + $q) }}" aria-label="Edit sub-group {{ $s->name }}">Edit</a> <a href="{{ route('work-list.task.new', ['sub' => $s->id] + $q) }}" aria-label="Add a task to {{ $s->name }}">Add a task</a></h3>
    @if ($s->templates->isNotEmpty())<ul>@foreach ($s->templates as $t)<li class="mrow"><div class="trow-main"><a href="{{ route('work-list.task', $t->id) }}">{{ $t->title }}</a>@if ($t->description)<small>{{ $t->description }}</small>@endif</div><small>{{ $t->often() }}</small><span>@unless ($t->is_active)<span class="tag plain">Hidden</span>@endunless</span></li>@endforeach</ul>@endif
    @endforeach
</section>
@endforeach
@endsection
