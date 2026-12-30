@extends('layouts.app')
@section('title', 'Log a request')
@section('content')
@php($pre = $projects->firstWhere('id', (int) request('project')))
<div class="head"><div><h1>Log a request</h1><p class="lead">Something a client told you by phone, message or email. It's reviewed before it becomes a task.</p></div></div>
@if ($clients->isEmpty())
    <section class="panel"><p class="empty">Requests belong to a client, and there are none you can see yet. {{ auth()->user()->allows('manage') ? '' : 'Ask a manager to add the client or add you to their project.' }}</p>@if (auth()->user()->allows('manage'))<p class="pad"><a class="btn" href="{{ route('clients.create') }}">Add a client</a></p>@endif</section>
@else
<form method="post" action="{{ route('issues.store') }}" class="split" data-client-projects>@csrf
    <div class="panel form">
    <x-field label="Summary" name="title"><input name="title" required maxlength="200" value="{{ old('title') }}"></x-field>
    <x-field label="What happened, or what do they want?" name="description"><textarea name="description" rows="5" maxlength="20000">{{ old('description') }}</textarea></x-field>
    <x-field label="What did they expect?" name="expected" optional><textarea name="expected" rows="2" maxlength="5000">{{ old('expected') }}</textarea></x-field>
        <x-field label="Page address" name="page_url" optional><input type="text" inputmode="url" autocapitalize="none" spellcheck="false" name="page_url" maxlength="500" value="{{ old('page_url') }}" placeholder="www.example.com"></x-field>
    <p class="hint">You can attach screenshots on the next screen.</p>
    </div>
    <aside><section class="panel form"><h2>Who it is for</h2>
        <x-field label="Client" name="organization_id"><select name="organization_id" required data-client><x-options :list="$clients->pluck('name', 'id')" :value="old('organization_id', $pre?->organization_id ?? request('client'))" empty="Choose a client" /></select></x-field>
        <x-field label="Project" name="project_id" optional><select name="project_id">@include('partials.project-options', ['empty' => 'Not sure yet', 'value' => old('project_id', $pre?->id)])</select></x-field>
        <x-field label="What kind of request is it?" name="type"><select name="type" required><x-options :list="config('teams.issue_types')" :value="old('type', 'bug')" /></select></x-field>
        <x-field label="How badly does it affect them?" name="severity"><select name="severity" required><x-options :list="[0 => 'Critical: they can\'t work', 1 => 'High: something important is broken', 2 => 'Normal', 3 => 'Low: a small thing']" :value="old('severity', 2)" /></select></x-field>
        <x-field label="Who raised it?" name="raised_by" optional><input name="raised_by" maxlength="120" value="{{ old('raised_by') }}"></x-field>
    </section>
    <footer><a class="btn ghost" href="{{ route('issues.index') }}">Cancel</a><button class="btn">Log request</button></footer></aside>
</form>
@endif
@endsection
