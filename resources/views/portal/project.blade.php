@extends('layouts.portal')
@section('title', $project->name)
@section('content')
@php($pct = $project->shared_count ? (int) round($project->shared_done_count / $project->shared_count * 100) : 0)
<div class="head"><div><p class="crumb"><a href="{{ route('portal.projects') }}">Projects</a></p><h1>{{ $project->name }}</h1></div></div>
<div class="bento">
    <section class="panel lit w5">
        <div class="row"><div><p class="fig giant">{{ $project->shared_done_count }}</p><p class="say">of {{ $project->shared_count }} {{ Str::plural('piece', $project->shared_count) }} of work done</p></div><div class="ring-b"><x-ring :value="$pct" size="84" :text="$pct.'%'" :label="$pct.'% done'" /></div></div>
        <p class="foot">{{ $project->status === 'active' ? '' : config("teams.project_statuses.{$project->status}").'. ' }}{{ $project->due_date ? 'Due '.$project->due_date->format('j F Y').'.' : '' }}{{ $project->manager ? ' Your contact is '.$project->manager->name.'.' : '' }}</p>
    </section>
    <section class="panel w7">
        @if ($approvals->isNotEmpty())<header><h2>Needs your answer</h2></header><ul class="plain">@foreach ($approvals as $a)<li><a href="{{ route('portal.approval', $a->id) }}">{{ $a->title }}</a><small>since {{ $a->created_at->format('j M') }}</small></li>@endforeach</ul>
        @elseif ($updates->isNotEmpty())<header><h2>News from Meriity</h2></header>@include('portal.updates')
        @else<header><h2>News from Meriity</h2></header><p class="empty">Updates about this project will show here.</p>@endif
    </section>
    @foreach ($groups as $name => $tasks)
        <section class="panel w6"><header><h2>{{ $name }}</h2><span class="count">{{ $tasks->count() }}</span></header>
            <ul class="plain">@foreach ($tasks as $t)<li><a href="{{ route('portal.work', $t->id) }}">{{ $t->title }}</a><small>{{ $t->due_date ? 'due '.$t->due_date->format('j M') : '' }}</small></li>@endforeach</ul></section>
    @endforeach
    @if ($done->isNotEmpty())<section class="panel w6"><header><h2>Done</h2><span class="count">{{ $done->count() }}</span></header><ul class="plain long-list">@foreach ($done as $t)<li><a href="{{ route('portal.work', $t->id) }}">{{ $t->title }}</a><small>{{ $t->completed_at?->copy()->setTimezone(config('teams.timezone'))->format('j M') }}</small></li>@endforeach</ul></section>@endif
    @if ($groups->isEmpty() && $done->isEmpty())<section class="panel w12"><p class="empty">The plan for this project will show here.</p></section>@endif
    @if ($approvals->isNotEmpty() && $updates->isNotEmpty())<section class="panel w6"><header><h2>News from Meriity</h2></header>@include('portal.updates')</section>@endif
    @if ($requests->isNotEmpty())<section class="panel w6"><header><h2>Open requests</h2></header><ul class="plain">@foreach ($requests as $i)<li><a href="{{ route('portal.request', $i->id) }}">{{ $i->title }}</a><small>{{ config("teams.client_issue_statuses.{$i->status}") }}</small></li>@endforeach</ul></section>@endif
</div>
@endsection
