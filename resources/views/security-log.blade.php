@extends('layouts.app')
@section('title', 'Security log')
@section('content')
<div class="head"><div><h1>Security log</h1><p class="lead">Sign-ins, and changes to accounts, projects and clients.</p></div></div>
<section class="panel scroll" tabindex="0" aria-label="Security log"><table class="table log"><thead><tr><th>When</th><th>Who</th><th>What</th><th>About</th><th>IP address</th></tr></thead><tbody>
@foreach ($logs as $l)<tr><td>{{ \App\Support\Dates::stamp($l->created_at) }}</td><td>{{ $l->user?->name ?? '–' }}</td><td>{{ ucfirst($l->action) }}</td><td>{{ $l->subject }}@if ($l->details)<small class="sub">{{ collect($l->details)->map(fn ($v, $k) => str_replace('_', ' ', $k).': '.(is_array($v) ? implode(', ', $v) : (is_bool($v) ? ($v ? 'yes' : 'no') : $v)))->implode(' · ') }}</small>@endif</td><td>{{ $l->ip }}</td></tr>@endforeach
</tbody></table></section>
{{ $logs->links('partials.pages') }}
@endsection
