@extends('layouts.app')
@section('title', 'Master checklists')
@section('content')
@include('work-list.tabs')
<form class="filters" data-auto><select name="group" aria-label="Group"><option value="">Every group</option><option value="all" @selected(request('group') === 'all')>General items</option><x-options :list="$groups->pluck('name', 'slug')" :value="request('group')" /></select><button class="btn ghost sm">Apply</button><small>Everything in a phase has to be ticked before a project moves on.</small></form>
@foreach (config('teams.project_phases') as $k => $l)
<section class="panel" id="{{ $k }}">
    <header><h2>{{ $l }}</h2><a href="{{ route('work-list.item.new', array_filter(['phase' => $k, 'group' => request('group') === 'all' ? null : request('group')])) }}">Add an item</a></header>
    @if (! $items->get($k))<p class="empty">Nothing in this checklist.</p>@else<ul>@foreach ($items[$k] as $i)
        <li class="mrow"><div class="trow-main"><a href="{{ route('work-list.item', $i->id) }}">{{ $i->title }}</a></div><small>{{ $i->group?->name ?? 'Every client project' }}@if ($i->type), {{ mb_strtolower(config("teams.project_types.{$i->type}")) }} only @endif</small><span>@unless ($i->is_active)<span class="tag plain">Hidden</span>@endunless</span></li>
    @endforeach</ul>@endif
</section>
@endforeach
@endsection
