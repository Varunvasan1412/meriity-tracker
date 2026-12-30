@extends('layouts.app')
@section('title', 'Projects')
@section('content')
<div class="head"><h1>Projects</h1>@if (auth()->user()->allows('manage'))<a class="btn ghost" href="{{ route('projects.create') }}">New project</a>@endif</div>
<form class="filters" data-auto>
    <x-search :value="$search" label="Search projects or clients" />
    <select name="status" aria-label="Status"><option value="open" @selected($status === 'open')>Open projects</option><x-options :list="config('teams.project_statuses')" :value="$status" /><option value="all" @selected($status === 'all')>All projects</option></select>
    <select name="client" aria-label="Client"><x-options :list="$clients" :value="$client" empty="Any client" /></select>
    <select name="type" aria-label="Type"><x-options :list="config('teams.project_types')" :value="$type" empty="Any type" /></select>
    <x-service-filter :value="request('service')" />
    <button class="btn ghost sm">Apply</button>
    @if ($search !== '' || $client || request('service') || $type || $status !== 'open')<a href="{{ route('projects.index') }}">Clear</a>@endif
</form>
<section class="panel">
    @if ($projects->isEmpty())
        <p class="empty">{{ $search !== '' || $client || request('service') || $type || $status !== 'open' ? 'No projects match.' : (auth()->user()->allows('manage') ? 'No projects yet. Create the first one, for example an internal test project.' : "You're not in a project yet. A manager can add you to one.") }}</p>
    @else<ul class="tlist">@foreach ($projects as $p)<x-project-card :project="$p" />@endforeach</ul>@endif
</section>
{{ $projects->links('partials.pages') }}
@endsection
