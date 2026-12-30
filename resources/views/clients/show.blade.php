@extends('layouts.app')
@section('title', $client->name)
@section('content')
@php($manage = auth()->user()->allows('manage'))
<div class="head"><div><p class="crumb"><a href="{{ route('clients.index') }}">Clients</a></p><h1>{{ $client->name }}</h1></div><div class="acts"><a class="btn ghost" href="{{ route('issues.create', ['client' => $client->id]) }}">Log a request</a>@if ($manage)<a class="btn ghost" href="{{ route('clients.edit', $client->id) }}">Edit client</a>@endif</div></div>
@if ($standing['rows'])@include('clients.standing', $standing)@endif
<div class="split">
    <div>
        @if ($approvals->isNotEmpty())<section class="panel"><header><h2>Waiting for their answer</h2></header><ul class="plain">@foreach ($approvals as $a)<li><a href="{{ route('tasks.show', $a->task_id) }}">{{ $a->title }}</a><small>since {{ $a->created_at->format('j M') }}</small></li>@endforeach</ul></section>@endif
        <section class="panel"><header><h2>Projects</h2>@if ($manage)<a href="{{ route('projects.create', ['client' => $client->id]) }}">New project</a>@endif</header>@if ($projects->isEmpty())<p class="empty">No projects.</p>@else<ul class="tlist slim">@foreach ($projects as $p)<x-project-card :project="$p" />@endforeach</ul>@endif</section>
        <section class="panel"><header><h2>Open requests</h2></header>@if ($issues->isEmpty())<p class="empty">No open requests.</p>@else<ul class="tlist">@foreach ($issues as $i)<x-issue-row :issue="$i" :client="false" />@endforeach</ul>@endif</section>
        @if ($manage)@include('clients.people', ['base' => 'clients.people', 'args' => ['id' => $client->id]])@endif
        <section class="panel" id="updates"><header><h2>News for {{ $client->name }}</h2></header>
            @if (auth()->user()->allows('assign'))
                <form method="post" action="{{ route('clients.tell', $client->id) }}" class="reply first">@csrf
                    <textarea name="body" rows="3" required maxlength="3000" aria-label="News" placeholder="The new home page is ready for you to look at">{{ $errors->update->any() ? old('body') : '' }}</textarea>
                    @if ($errors->update->any())<span class="err" role="alert">{{ $errors->update->first() }}</span>@endif
                    <div class="reply-foot"><select name="project_id" aria-label="About which project" class="slim-select"><x-options :list="$projects->whereNotIn('status', ['planning', 'archived'])->pluck('name', 'id')" :value="null" empty="About everything" /></select><button class="btn ghost sm">Post to the client</button></div></form>
            @endif
            @if ($updates->isNotEmpty())<ul class="news">@foreach ($updates as $u)<li><div class="prose">@text($u->body)</div><small>{{ $u->user?->name }}, {{ \App\Support\Dates::stamp($u->created_at) }}@if ($u->project) · {{ $u->project->name }}@endif</small>@if (auth()->user()->allows('assign'))<form method="post" action="{{ route('clients.untell', [$client->id, $u->id]) }}" data-confirm="Remove this? The client won't see it any more.">@csrf @method('delete')<button class="link danger">Remove</button></form>@endif</li>@endforeach</ul>@endif
        </section>
    </div>
    <aside><section class="panel"><dl class="props">
        <div><dt>Contact</dt><dd>{{ $client->contact_name ?: 'Not set' }}</dd></div>
        <div><dt>Email</dt><dd>@if ($client->contact_email)<a href="mailto:{{ $client->contact_email }}">{{ $client->contact_email }}</a>@else Not set @endif</dd></div>
        <div><dt>Phone</dt><dd>{{ $client->contact_phone ?: 'Not set' }}</dd></div>
        <div><dt>Website</dt><dd>@if ($client->website)<a href="{{ $client->website }}" target="_blank" rel="noopener noreferrer">{{ preg_replace('~^https?://~', '', $client->website) }}</a>@else Not set @endif</dd></div>
    </dl>@if ($client->notes)<h3>Notes</h3><div class="prose pad">@text($client->notes)</div>@endif</section></aside>
</div>
@endsection
