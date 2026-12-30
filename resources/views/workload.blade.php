@extends('layouts.app')
@section('title', 'Workload')
@section('content')
<div class="head"><div><h1>Workload</h1><p class="lead">The next 7 days. It counts what's left of the estimates on work that is late, due by then or already started. Tasks without an estimate count as {{ config('teams.workload.no_estimate_hours') }} hours.</p></div></div>
<form class="filters" data-auto><x-service-filter :value="$service" /><button class="btn ghost sm">Apply</button>@if ($service)<small>People on these projects. Their hours count all their work.</small>@endif</form>
<div class="bento">
    <section class="panel w7">
        <header><h2>Who is booked</h2></header>
        <ul>@foreach ($people as $u)@php($l = $load[$u->id])
            <li><a class="load wide" href="{{ route('tasks.index', ['assignee' => $u->id]) }}"><x-avatar :user="$u" name /><span><x-meter :value="$l['percent']" :level="$l['level'] === 'good' ? null : $l['level']" :of="20" :label="$l['percent'].'% booked'" /><small>{{ $l['hours'] }} of {{ $l['capacity'] + 0 }} hours{{ $l['guessed'] ? ", {$l['guessed']} without an estimate" : '' }}</small></span><span><b @class(['fig', 'hot' => $l['level'] === 'risk'])>{{ min($l['percent'], 999) }}%</b><small>{{ $l['label'] }}</small></span></a></li>
        @endforeach</ul>
    </section>
    <div class="stack w5">
        <section class="panel grow">
            <header><h2>Work nobody has</h2></header>
            @if ($free->isEmpty())<p class="empty">{{ $service ? 'Every ready task in this service has someone on it.' : "Every task that's ready has someone on it." }}</p>@else
            <ul class="give">@foreach ($free as $t)@php($s = $suggest[$t->id])
                <li><div class="trow-main"><a href="{{ route('tasks.show', $t->id) }}">{{ $t->title }}</a><small>{{ $t->project->name }} · <x-due :task="$t" />{{ $t->assignee ? ' · still with '.$t->assignee->name.', who is switched off' : '' }}</small>
                    <small>@if ($s)<b>{{ $s[0]->name }}</b> could take it: {{ $s[1] }}.@else Nobody on the project has room. @endif</small></div>
                    @if ($s)<form method="post" action="{{ route('workload.assign', $t->id) }}">@csrf<input type="hidden" name="assignee_id" value="{{ $s[0]->id }}"><button class="btn ghost sm">Give to {{ Str::before($s[0]->name, ' ') }}</button></form>@endif</li>
            @endforeach</ul>@endif
        </section>
        @if ($move->isNotEmpty())
        <section class="panel">
            <header><h2>Could move</h2><small>from people who are overbooked</small></header>
            <ul class="give">@foreach ($move as [$t, $s])
                <li><div class="trow-main"><a href="{{ route('tasks.show', $t->id) }}">{{ $t->title }}</a><small>{{ $t->assignee->name }} · <x-due :task="$t" /></small><small><b>{{ $s[0]->name }}</b> could take it: {{ $s[1] }}.</small></div>
                    <form method="post" action="{{ route('workload.assign', $t->id) }}">@csrf<input type="hidden" name="assignee_id" value="{{ $s[0]->id }}"><button class="btn ghost sm">Move to {{ Str::before($s[0]->name, ' ') }}</button></form></li>
            @endforeach</ul>
        </section>
        @endif
    </div>
</div>
@endsection
