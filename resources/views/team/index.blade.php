@extends('layouts.app')
@section('title', 'Team')
@section('content')
<div class="head"><h1>Team</h1><a class="btn ghost" href="{{ route('team.create') }}">Add someone</a></div>
<section class="panel scroll" tabindex="0" aria-label="Team"><table class="table staff"><thead><tr><th>Name</th><th>Role</th><th class="num">Projects</th><th>Two-step sign-in</th><th>Last sign-in</th><th class="act"><span class="sr">Edit</span></th></tr></thead><tbody>
@foreach ($people as $p)<tr @class(['off' => ! $p->is_active])><td><x-avatar :user="$p" name /><small class="sub">{{ $p->email }}{{ $p->job_title ? ' · '.$p->job_title : '' }}</small></td><td>{{ $p->roleLabel() }}@unless ($p->is_active) <span class="tag">Switched off</span>@endunless</td><td class="num">{{ $p->allows('all_projects') ? 'All' : $p->projects_count }}</td><td>{{ $p->hasTwoFactor() ? 'On' : 'Off' }}</td><td>{{ \App\Support\Dates::stamp($p->last_login_at) }}</td><td class="act">@if ($p->role !== 'owner' || auth()->user()->allows('owners'))<a href="{{ route('team.edit', $p->id) }}" aria-label="Edit {{ $p->name }}">Edit</a>@endif</td></tr>@endforeach
</tbody></table></section>
@endsection
