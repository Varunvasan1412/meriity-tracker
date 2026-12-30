@extends('layouts.app')
@section('title', 'Clients')
@section('content')
<div class="head"><h1>Clients</h1>@if (auth()->user()->allows('manage'))<a class="btn ghost" href="{{ route('clients.create') }}">Add a client</a>@endif</div>
<section class="panel">@if ($clients->isEmpty())<p class="empty">{{ auth()->user()->allows('manage') ? 'No clients yet. Add one, then create a project for them.' : 'You\'ll see the clients of the projects you\'re in.' }}</p>@else
<div class="scroll" tabindex="0" role="region" aria-label="Clients"><table class="table"><thead><tr><th>Client</th><th>Contact</th><th class="num">Open projects</th><th class="num">Open requests</th></tr></thead><tbody>
@foreach ($clients as $c)<tr><td><a href="{{ route('clients.show', $c->id) }}"><b>{{ $c->name }}</b></a>@unless ($c->is_active) <span class="tag">Inactive</span>@endunless</td><td>{{ $c->contact_name ?: '–' }}</td><td class="num">{{ $c->open_projects }}</td><td class="num">{{ $c->open_issues }}</td></tr>@endforeach
</tbody></table></div>@endif</section>
@endsection
