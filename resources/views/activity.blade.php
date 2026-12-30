@extends('layouts.app')
@section('title', 'Activity')
@section('content')
<div class="head"><div><h1>Activity</h1><p class="lead">Every change to tasks, requests and phases in the projects you can see.</p></div></div>
<form class="filters" data-auto><select name="project" aria-label="Project"><x-options :list="$projects->pluck('name', 'id')" :value="request('project')" empty="Any project" /></select><select name="person" aria-label="Person"><x-options :list="$people->pluck('name', 'id')" :value="request('person')" empty="Anyone" /></select><button class="btn ghost sm">Apply</button></form>
<section class="panel">@if ($events->isEmpty())<p class="empty">Nothing here yet.</p>@else<x-history :events="$events" where />@endif</section>
{{ $events->links('partials.pages') }}
@endsection
