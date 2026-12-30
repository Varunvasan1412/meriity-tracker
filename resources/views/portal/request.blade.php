@extends('layouts.portal')
@section('title', $issue->ref().' '.$issue->title)
@section('content')
<div class="head"><div><p class="crumb"><a href="{{ route('portal.requests') }}">Requests</a> / {{ $issue->ref() }}</p><h1 class="long">{{ $issue->title }}</h1></div></div>
@if ($issue->status === 'needs_info')<div class="flash error"><b>We need more information.</b> Reply in the conversation and we'll carry on.</div>@endif
<div class="split">
    <div>
        <section class="panel"><header><h2>What you told us</h2></header><div class="prose pad">@if ($issue->description)@text($issue->description)@else<p class="mute">No details.</p>@endif</div>
            @if ($issue->expected)<h3>What should happen</h3><div class="prose pad">@text($issue->expected)</div>@endif
            @if ($issue->page_url)<p class="pad from">Page: <a href="{{ $issue->page_url }}" target="_blank" rel="noopener noreferrer nofollow">{{ $issue->page_url }}</a></p>@endif</section>
        @include('portal.talk', ['subject' => $issue, 'type' => 'issues'])
    </div>
    <aside>
        <section class="panel"><header><h2>Progress</h2></header><ol class="track">@foreach ($steps as $s)<li @class(['now' => $loop->last])><b>{{ $s['label'] }}</b><small>{{ \App\Support\Dates::stamp($s['at']) }}</small>@if ($s['note'])<p>{{ $s['note'] }}</p>@endif</li>@endforeach</ol></section>
        @if ($issue->tasks->isNotEmpty())<section class="panel"><header><h2>The work</h2></header><ul class="plain">@foreach ($issue->tasks as $t)<li><a href="{{ route('portal.work', $t->id) }}">{{ $t->title }}</a><small>{{ config("teams.client_task_statuses.{$t->status}") }}</small></li>@endforeach</ul></section>@endif
        <section class="panel"><dl class="props">
            <div><dt>Kind</dt><dd>{{ \App\Http\Controllers\PortalController::ASKS[$issue->type] ?? config("teams.issue_types.{$issue->type}") }}</dd></div>
            @if ($issue->raised_by)<div><dt>Asked by</dt><dd>{{ $issue->raised_by }}</dd></div>@endif
            @if ($issue->project)<div><dt>Project</dt><dd><a href="{{ route('portal.project', $issue->project_id) }}">{{ $issue->project->name }}</a></dd></div>@endif
        </dl></section>
    </aside>
</div>
@endsection
