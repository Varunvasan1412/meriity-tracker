@extends('layouts.portal')
@section('title', $task->title)
@section('content')
<div class="head"><div><p class="crumb"><a href="{{ route('portal.project', $task->project_id) }}">{{ $task->project->name }}</a></p><h1 class="long">{{ $task->title }}</h1></div>
    @if ($open)<div class="acts"><a class="btn" href="{{ route('portal.approval', $open->id) }}">Give your answer</a></div>@endif</div>
<div class="split">
    <div>@include('portal.talk', ['subject' => $task, 'type' => 'tasks'])</div>
    <aside><section class="panel"><dl class="props">
        <div><dt>Status</dt><dd><x-client-status :value="$task->status" /></dd></div>
        <div><dt>{{ $task->completed_at ? 'Finished' : 'Due' }}</dt><dd>{{ $task->completed_at ? $task->completed_at->copy()->setTimezone(config('teams.timezone'))->format('j M Y') : ($task->due_date?->format('D j M Y') ?? 'No date yet') }}</dd></div>
        <div><dt>Number</dt><dd>{{ $task->ref() }}</dd></div>
    </dl></section>
    @php($asked = $task->approvals->where('status', '<>', 'withdrawn'))
    @if ($asked->isNotEmpty())<section class="panel"><header><h2>Approvals</h2></header><ul class="plain">@foreach ($asked as $a)<li><a href="{{ route('portal.approval', $a->id) }}">{{ $a->title }}</a><small>{{ $a->isOpen() ? 'Waiting for you' : config("teams.approval_statuses.{$a->status}") }}</small></li>@endforeach</ul></section>@endif
    </aside>
</div>
@endsection
