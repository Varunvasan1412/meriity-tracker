@extends('layouts.app')
@section('title', $issue->ref().' '.$issue->title)
@section('content')
@php($made = $issue->tasks)
@php($name = $made->isEmpty() ? ($issue->isOpen() ? 'Convert to task' : 'Reopen as a task') : ($issue->isOpen() ? 'Add another task' : 'Reopen with another task'))
@php($own = $projects->where('organization_id', $issue->organization_id))
<div class="head">
    <div><p class="crumb"><a href="{{ route('issues.index') }}">Requests</a> / {{ $issue->ref() }}</p><h1 class="long">{{ $issue->title }}</h1></div>
    @if ($canTriage)<div class="acts"><button type="button" @class(['btn', 'ghost' => $made->isNotEmpty() || ! $issue->isOpen()]) data-open="convert">{{ $name }}</button>
        @if ($made->isNotEmpty())<a @class(['btn', 'ghost' => $finished || ! $issue->isOpen()]) href="{{ $made->count() === 1 ? route('tasks.show', $made->first()->id) : '#tasks' }}">{{ $made->count() === 1 ? 'Open task' : "See its {$made->count()} tasks" }}</a>@endif</div>@endif
</div>
@if ($finished)
<form method="post" action="{{ route('issues.resolve', $issue->id) }}" class="ask-done">@csrf
    <p><b>The work for this request is finished.</b> Check it, then mark the request as resolved. {{ config('teams.client_portal') ? 'The client will see it as resolved.' : '' }}</p><button class="btn">Mark as resolved</button>
</form>
@endif
<div class="split"@if ($wasNew) data-first-look @endif>
    <div>
        <section class="panel"><header><h2>What the client said</h2></header>
            <div class="prose pad">@if ($issue->description)@text($issue->description)@else<p class="mute">No details.</p>@endif</div>
            @if ($issue->expected)<h3>What they expected</h3><div class="prose pad">@text($issue->expected)</div>@endif
            @if ($issue->page_url)<p class="pad from">Page: <a href="{{ $issue->page_url }}" target="_blank" rel="noopener noreferrer nofollow">{{ $issue->page_url }}</a></p>@endif
        </section>
        @if ($issue->tasks->isNotEmpty())<section class="panel" id="tasks"><header><h2>Tasks from this request</h2></header><ul class="tlist">@foreach ($issue->tasks as $t)<x-task-row :task="$t->setRelation('project', $t->project->setRelation('organization', $issue->organization))" />@endforeach</ul></section>@endif
        <x-talk :subject="$issue" type="issues" />
    </div>
    <aside>
        @if ($canTriage)
            <form method="post" action="{{ route('issues.update', $issue->id) }}" class="panel form">@csrf @method('patch')
                <h2>Triage</h2>
                <x-field label="Status" name="status"><select name="status"><x-options :list="config('teams.issue_statuses')" :value="old('status', $issue->status)" /></select></x-field>
                <x-field label="Type" name="type"><select name="type"><x-options :list="config('teams.issue_types')" :value="old('type', $issue->type)" /></select></x-field>
                <x-field label="Severity" name="severity"><select name="severity"><x-options :list="config('teams.priorities')" :value="old('severity', $issue->severity)" /></select></x-field>
                <x-field label="Owner" name="owner_id"><select name="owner_id"><x-options :list="$people->pluck('name', 'id')->union($issue->owner ? [$issue->owner_id => $issue->owner->name] : [])" :value="old('owner_id', $issue->owner_id)" empty="Nobody yet" /></select></x-field>
                <x-field label="Project" name="project_id"><select name="project_id">@include('partials.project-options', ['projects' => $own, 'empty' => 'Not set', 'value' => old('project_id', $issue->project_id)])</select></x-field>
                <x-field label="Note" name="note" hint="Kept with a status change. Needed when you decline."><input name="note" maxlength="400" value="{{ old('note') }}"></x-field>
                <button class="btn full">Save</button>
            </form>
        @endif
        <section class="panel"><dl class="props">
            <div><dt>Status</dt><dd><x-status :value="$issue->status" kind="issue" /></dd></div>
            <div><dt>Severity</dt><dd><x-priority :level="$issue->severity" /></dd></div>
            <div><dt>Client</dt><dd><a href="{{ route('clients.show', $issue->organization_id) }}">{{ $issue->organization->name }}</a></dd></div>
            <div><dt>Project</dt><dd>@if ($issue->project)<a href="{{ route('projects.show', $issue->project_id) }}">{{ $issue->project->name }}</a>@else Not set @endif</dd></div>
            <div><dt>Owner</dt><dd>@if ($issue->owner)<x-avatar :user="$issue->owner" name />@else Nobody yet @endif</dd></div>
            @if ($issue->raised_by)<div><dt>Raised by</dt><dd>{{ $issue->raised_by }}</dd></div>@endif
            <div><dt>Logged</dt><dd>{{ $issue->creator?->name }} <small>{{ \App\Support\Dates::stamp($issue->created_at) }}</small></dd></div>
        </dl></section>
        <section class="panel"><header><h2>History</h2></header><x-history :events="$events" /></section>
    </aside>
</div>
@if ($canTriage)
<dialog id="convert" class="dlg" aria-labelledby="conv-h" @if ($errors->convert->any()) data-autoopen @endif><form method="post" action="{{ route('issues.convert', $issue->id) }}">@csrf
    <header><h2 id="conv-h">{{ $name }}</h2><button type="button" class="x" data-close aria-label="Close"><x-icon name="close" /></button></header>
    @if ($own->isEmpty())
        <p class="empty">{{ $issue->organization->name }} has no project you can open. Create one first, then convert this.</p>
        @if (auth()->user()->allows('manage'))<a class="btn" href="{{ route('projects.create', ['client' => $issue->organization_id]) }}">New project</a>@endif
    @else
    <input type="hidden" name="after" value="{{ $lastTask }}">
    <p class="hint">The details are copied across, and the task and request stay linked.{{ $issue->isOpen() ? '' : ' The request opens again.' }}</p>
    <x-field label="Task" name="title" bag="convert"><input name="title" required maxlength="200" value="{{ $errors->convert->any() ? old('title') : ($made->isEmpty() ? $issue->title : '') }}"></x-field>
    <div class="grid2">
        <x-field label="Project" name="project_id" bag="convert"><select name="project_id" required>@include('partials.project-options', ['projects' => $own, 'empty' => 'Choose a project', 'value' => $errors->convert->any() ? old('project_id') : ($issue->project_id ?? ($own->count() === 1 ? $own->first()->id : null))])</select></x-field>
        <x-field label="Service" name="service" bag="convert" hidden><x-service-pick :projects="$own" :value="$errors->convert->any() ? old('service') : null" /></x-field>
        <x-field label="Assign to" name="assignee_id" bag="convert"><select name="assignee_id"><x-options :list="$people->pluck('name', 'id')" :value="$errors->convert->any() ? old('assignee_id') : null" empty="Nobody yet" /></select></x-field>
        <x-field label="Reviewer" name="reviewer_id" bag="convert"><select name="reviewer_id"><x-options :list="$people->pluck('name', 'id')" :value="$errors->convert->any() ? old('reviewer_id') : null" empty="No review needed" /></select></x-field>
        <x-field label="Priority" name="priority" bag="convert" hint="Suggested from the severity."><select name="priority"><x-options :list="config('teams.priorities')" :value="$errors->convert->any() ? old('priority') : $issue->severity" /></select></x-field>
        <x-field label="Due date" name="due_date" bag="convert"><input type="date" min="2000-01-01" max="2099-12-31" name="due_date" value="{{ $errors->convert->any() ? old('due_date') : '' }}"></x-field>
    </div>
    <footer><button type="button" class="btn ghost" data-close>Cancel</button><button class="btn">Create task</button></footer>
    @endif
</form></dialog>
@endif
@endsection
