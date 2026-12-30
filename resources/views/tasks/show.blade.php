@extends('layouts.app', ['currentProject' => $task->project_id])
@section('title', $task->ref().' '.$task->title)
@section('content')
@php($user = auth()->user())
@php($next = ['backlog' => 'ready', 'ready' => 'in_progress', 'in_progress' => $task->reviewer_id ? 'under_review' : 'completed', 'under_review' => 'completed', 'client_review' => 'completed', 'changes_requested' => 'in_progress', 'blocked' => 'in_progress'][$task->status] ?? null)
@php($next = $task->status === 'under_review' && $task->reviewer_id !== $user->id && ! $user->allows('assign') ? null : $next)
@php($asked = (bool) $task->approvals->first()?->isOpen())
@php($next = $asked && in_array($next, ['completed'], true) && ! $user->allows('assign') ? null : $next)
@php($verb = ['ready' => 'Mark ready', 'in_progress' => $task->status === 'blocked' ? 'Unblock and resume' : 'Start work', 'under_review' => 'Send for review', 'completed' => $task->status === 'under_review' ? 'Approve and complete' : 'Mark completed'][$next] ?? '')
<div class="head">
    <div><p class="crumb"><a href="{{ route('projects.show', $task->project_id) }}">{{ $task->project->name }}</a> / {{ $task->ref() }}</p><h1 class="long">{{ $task->title }}</h1></div>
    @if ($canWork)
        <div class="acts">
            @if ($next)<form method="post" action="{{ route('tasks.move', $task->id) }}" data-carry="work" @if ($asked && $next === 'completed') data-confirm="The client hasn't answered yet. Complete it anyway? They will no longer be asked to approve it." @endif>@csrf<input type="hidden" name="status" value="{{ $next }}"><button class="btn">{{ $verb }}</button></form>@endif
            <button type="button" class="btn ghost" data-open="move">Change status</button>
            @if ($canManage)<button type="button" class="btn ghost" data-open="edit">Edit</button>@endif
        </div>
    @endif
</div>
@if (! $errors->isEmpty() && ! $errors->hasAny(['body', 'files', 'files.*']))<div class="flash error" role="alert">{{ $errors->first() }}</div>@endif
@if ($task->status === 'blocked')<div class="flash error"><b>{{ config("teams.blocked_reasons.{$task->blocked_reason}") }}</b>{{ $task->blocked_note ? ': '.$task->blocked_note : '' }}</div>@endif
@if ($task->status === 'changes_requested')@php($last = $task->approvals->first())@php($why = $back?->note ?? ($last?->status === 'changes' ? $last->answer : null))<div class="flash error"><b>Changes requested{{ $back?->user ? ' by '.$back->user->name : '' }}</b>{{ $why ? ': '.$why : '. No note was left, so ask what should change.' }}</div>@endif
<div class="split">
    <div>
        <section class="panel"><header><h2>Description</h2></header>
            <div class="prose pad">@if ($task->description)@text($task->description)@else<p class="mute">No description.</p>@endif</div>
            @if ($task->issue)<p class="pad from">From client request <a href="{{ route('issues.show', $task->issue_id) }}">{{ $task->issue->ref() }}: {{ $task->issue->title }}</a></p>@endif
        </section>
        @if ($task->dependencies->isNotEmpty() || $task->dependents->isNotEmpty())
            <section class="panel"><header><h2>Dependencies</h2></header>
                @foreach ([['Must be finished first', $task->dependencies], ['Waiting for this task', $task->dependents]] as [$h, $list])@if ($list->isNotEmpty())<h3>{{ $h }}</h3><ul class="deps">@foreach ($list as $d)<li><x-status :value="$d->status" /><a href="{{ route('tasks.show', $d->id) }}">{{ $d->ref() }} {{ $d->title }}</a></li>@endforeach</ul>@endif @endforeach
            </section>
        @endif
        @if ($canWork)
            <section class="panel"><header><h2>Work done</h2></header>
                <form method="post" action="{{ route('tasks.update', $task->id) }}" class="pad work" id="work">@csrf @method('patch')<input type="hidden" name="opened" value="{{ $opened }}">
                    <x-field label="Completion evidence" name="evidence" hint="A link or a line that shows it's finished."><textarea name="evidence" rows="2" maxlength="5000">{{ old('evidence', $task->evidence) }}</textarea></x-field>
                    <x-field label="Hours spent" name="actual_hours"><input type="number" name="actual_hours" min="0" max="9999" step="0.25" value="{{ old('actual_hours', $task->actual_hours !== null ? (float) $task->actual_hours : '') }}"></x-field>
                    <button class="btn ghost sm">Save</button>
                </form></section>
        @elseif ($task->evidence)
            <section class="panel"><header><h2>Completion evidence</h2></header><div class="prose pad">@text($task->evidence)</div></section>
        @endif
        <x-talk :subject="$task" type="tasks" />
    </div>
    <aside>
        <section class="panel"><dl class="props">
            <div><dt>Status</dt><dd><x-status :value="$task->status" /></dd></div>
            <div><dt>Priority</dt><dd><x-priority :level="$task->priority" /></dd></div>
            <div><dt>Assignee</dt><dd><x-avatar :user="$task->assignee" name /></dd></div>
            <div><dt>Reviewer</dt><dd>@if ($task->reviewer)<x-avatar :user="$task->reviewer" name />@else None @endif</dd></div>
            @if ($task->collaborators->isNotEmpty())<div><dt>Collaborators</dt><dd>{{ $task->collaborators->pluck('name')->implode(', ') }}</dd></div>@endif
            <div><dt>Due</dt><dd><x-due :task="$task" />@if ($task->due_date) <small>{{ $task->due_date->format('j M Y') }}</small>@endif</dd></div>
            @if ($task->start_date)<div><dt>Start</dt><dd>{{ $task->start_date->format('j M Y') }}</dd></div>@endif
            <div><dt>Service</dt><dd>{{ config("teams.services.{$task->service}.label") ?? 'None' }}</dd></div>
            <div><dt>Category</dt><dd>{{ config("teams.categories.{$task->category}") ?? 'None' }}</dd></div>
            <div><dt>Hours</dt><dd>{{ $task->actual_hours !== null ? (float) $task->actual_hours : 0 }} spent{{ $task->estimate_hours !== null ? ' of '.(float) $task->estimate_hours.' estimated' : '' }}</dd></div>
            <div><dt>Client</dt><dd>{{ $task->project->organization?->name ?? 'Internal' }} <small>{{ $task->client_visible ? 'Client-visible task' : 'Internal task' }}</small></dd></div>
            <div><dt>Share</dt><dd><a href="{{ $whatsApp }}" target="_blank" rel="noopener noreferrer">Send on WhatsApp</a></dd></div>
            <div><dt>Created</dt><dd>{{ $task->creator?->name }} <small>{{ \App\Support\Dates::stamp($task->created_at) }}</small></dd></div>
        </dl></section>
        @if ($task->project->organization_id)@include('tasks.approval')@endif
        <section class="panel"><header><h2>History</h2></header><x-history :events="$events" /></section>
    </aside>
</div>
@if ($canWork)
<dialog id="move" class="dlg" aria-labelledby="move-h"><form method="post" action="{{ route('tasks.move', $task->id) }}" data-carry="work">@csrf
    <header><h2 id="move-h">Change status</h2><button type="button" class="x" data-close aria-label="Close"><x-icon name="close" /></button></header>
    <x-field label="Status" name="status"><select name="status" data-status-pick><x-options :list="$task->status === 'client_review' ? config('teams.task_statuses') : \Illuminate\Support\Arr::except(config('teams.task_statuses'), 'client_review')" :value="$task->status" /></select></x-field>
    @if ($asked && $user->allows('assign'))<p class="hint">The client has been asked to approve this. Choosing another status takes that request back.</p>
    @elseif ($task->project->organization_id && $user->allows('assign') && $task->status !== 'client_review')<p class="hint">To send it to the client, use Ask {{ $task->project->organization->name }} to approve, on this page.</p>@endif
    <div data-when="blocked"><x-field label="What's blocking it?" name="reason"><select name="reason"><x-options :list="config('teams.blocked_reasons')" :value="$task->blocked_reason ?? 'client'" /></select></x-field></div>
    <x-field label="Note" name="note" optional><input name="note" maxlength="400" value="{{ $task->blocked_note }}"></x-field>
    <footer><button type="button" class="btn ghost" data-close>Cancel</button><button class="btn">Save</button></footer>
</form></dialog>
@endif
@if ($canManage)
<dialog id="edit" class="dlg wide" aria-labelledby="edit-h" @if ($errors->hasAny(['title', 'description', 'category', 'service', 'priority', 'start_date', 'due_date', 'estimate_hours', 'dependencies', 'collaborators', 'client_visible', 'assignee_id', 'reviewer_id'])) data-autoopen @endif>
    <form method="post" action="{{ route('tasks.update', $task->id) }}">@csrf @method('patch')<input type="hidden" name="full" value="1"><input type="hidden" name="opened" value="{{ $opened }}">
        <header><h2 id="edit-h">Edit {{ $task->ref() }}</h2><button type="button" class="x" data-close aria-label="Close"><x-icon name="close" /></button></header>
        <x-field label="Title" name="title"><input name="title" required maxlength="200" value="{{ old('title', $task->title) }}"></x-field>
        <x-field label="Description" name="description"><textarea name="description" rows="5" maxlength="20000">{{ old('description', $task->description) }}</textarea></x-field>
        <div class="grid3">
            @if ($user->allows('assign'))
                @php($with = fn ($p) => $people->mapWithKeys(fn ($u) => [$u->id => $u->name.' ('.$load[$u->id]['percent'].'% booked)'])->union($p ? [$p->id => $p->name] : []))
                <x-field label="Assignee" name="assignee_id"><select name="assignee_id"><x-options :list="$with($task->assignee)" :value="old('assignee_id', $task->assignee_id)" empty="Nobody" /></select></x-field>
                <x-field label="Reviewer" name="reviewer_id"><select name="reviewer_id"><x-options :list="$with($task->reviewer)" :value="old('reviewer_id', $task->reviewer_id)" empty="No review needed" /></select></x-field>
            @endif
            <x-field label="Priority" name="priority"><select name="priority"><x-options :list="config('teams.priorities')" :value="old('priority', $task->priority)" /></select></x-field>
            @if (count($task->project->services) > 1)<x-field label="Service" name="service"><select name="service"><x-options :list="$task->project->serviceLabels()" :value="old('service', $task->service)" /></select></x-field>@endif
            <x-field label="Category" name="category"><select name="category"><x-options :list="config('teams.categories')" :value="old('category', $task->category)" empty="None" /></select></x-field>
            <x-field label="Start date" name="start_date"><input type="date" min="2000-01-01" max="2099-12-31" name="start_date" value="{{ old('start_date', $task->start_date?->format('Y-m-d')) }}"></x-field>
            <x-field label="Due date" name="due_date"><input type="date" min="2000-01-01" max="2099-12-31" name="due_date" value="{{ old('due_date', $task->due_date?->format('Y-m-d')) }}"></x-field>
            <x-field label="Estimate in hours" name="estimate_hours"><input type="number" name="estimate_hours" min="0" max="9999" step="0.25" value="{{ old('estimate_hours', $task->estimate_hours !== null ? (float) $task->estimate_hours : '') }}"></x-field>
        </div>
        @if ($user->allows('assign'))
            <fieldset class="picks"><legend>Collaborators</legend><p class="hint">They can update the task. The assignee stays responsible for it.</p>
                @foreach ($people->concat($task->collaborators)->unique('id') as $p)<label><input type="checkbox" name="collaborators[]" value="{{ $p->id }}" @checked(old('full') ? in_array((string) $p->id, (array) old('collaborators', []), true) : $task->collaborators->contains('id', $p->id))><span>{{ $p->name }}</span></label>@endforeach</fieldset>
        @endif
        @if ($siblings->isNotEmpty())
            <fieldset class="picks tall"><legend>Tasks that must be finished first</legend>
                @foreach ($siblings as $s)<label><input type="checkbox" name="dependencies[]" value="{{ $s->id }}" @checked(old('full') ? in_array((string) $s->id, (array) old('dependencies', []), true) : $task->dependencies->contains('id', $s->id))><span>{{ $s->ref() }} {{ $s->title }}</span></label>@endforeach</fieldset>
        @endif
        <input type="hidden" name="client_visible" value="0">
        <label class="check"><input type="checkbox" name="client_visible" value="1" @checked(old('client_visible', $task->client_visible))><span><b>Client-visible</b><small>The client sees the title, status and due date, and anything you mark client-visible. Never the description or internal notes.</small></span></label>
        <x-field label="Why are you changing it?" name="note" optional hint="Kept in the history with priority, date and assignee changes."><input name="note" maxlength="400" value="{{ old('note') }}"></x-field>
        <footer><button type="button" class="btn ghost" data-close>Cancel</button><button class="btn">Save task</button></footer>
    </form>
    <form method="post" action="{{ route('tasks.destroy', $task->id) }}" class="del" data-confirm="Delete {{ $task->ref() }}? It disappears from the project. Its history is kept.">@csrf @method('delete')<button class="link danger">Delete this task</button></form>
</dialog>
@endif
@endsection
