@extends('layouts.app')
@section('title', 'Requests')
@section('content')
<div class="head"><div><h1>Requests</h1><p class="lead">{{ $open }} open{{ $undecided || $unseen ? ', ' : '' }}@if ($undecided)<a href="{{ route('issues.index', ['status' => 'waiting']) }}">{{ $undecided }} waiting for a decision</a>@elseif ($unseen)<a href="{{ route('issues.index', ['status' => 'unseen']) }}">{{ $unseen }} new or changed since you last looked</a>@endif</p></div>
    <div class="acts">@if ($unseen)<form method="post" action="{{ route('issues.seen') }}">@csrf<button class="btn ghost">Mark all as seen</button></form>@endif<a class="btn ghost" href="{{ route('issues.create') }}">Log a request</a></div></div>
<form class="filters" data-auto>
    <select name="status" aria-label="Status"><option value="open" @selected($status === 'open')>Open</option>@if ($decides)<option value="waiting" @selected($status === 'waiting')>Waiting for a decision</option><option value="unowned" @selected($status === 'unowned')>Nobody owns it</option>@else<option value="unseen" @selected($status === 'unseen')>New or changed</option>@endif<x-options :list="config('teams.issue_statuses')" :value="$status" /><option value="all" @selected($status === 'all')>All</option></select>
    <select name="client" aria-label="Client"><x-options :list="$clients->pluck('name', 'id')" :value="request('client')" empty="Any client" /></select>
    <x-service-filter :value="request('service')" />
    <select name="type" aria-label="Type"><x-options :list="config('teams.issue_types')" :value="request('type')" empty="Any type" /></select>
    <select name="severity" aria-label="Severity"><x-options :list="config('teams.priorities')" :value="request('severity')" empty="Any severity" /></select>
    <button class="btn ghost sm">Apply</button>
</form>
<section class="panel">@if ($issues->isEmpty())<p class="empty">{{ $status === 'open' && ! request('client') && ! request('type') && request('severity') === null && ! request('service') ? 'No open requests. When a client calls, messages or emails about something, log it here.' : ($status === 'waiting' ? 'Nothing is waiting for a decision.' : ($status === 'unowned' ? 'Every request has an owner.' : ($status === 'unseen' ? 'You have seen everything.' : 'No requests match.'))) }}</p>@else<ul class="tlist">@foreach ($issues as $i)<x-issue-row :issue="$i" :mark="$marks->contains($i->id) ? ($decides ? 'Waiting for your decision' : 'New or changed') : null" :why="$finished->contains($i->id) ? 'Work finished, check and resolve' : null" />@endforeach</ul>@endif</section>
{{ $issues->links('partials.pages') }}
@endsection
