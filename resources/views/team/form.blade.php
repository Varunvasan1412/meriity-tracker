@extends('layouts.app')
@section('title', $person->exists ? 'Edit '.$person->name : 'Add someone')
@section('content')
@php($self = $person->id === auth()->id())
<div class="head"><div><p class="crumb"><a href="{{ route('team.index') }}">Team</a></p><h1>{{ $person->exists ? $person->name : 'Add someone' }}</h1></div></div>
@if (session('temp_password'))
    <section class="panel secret"><h2>Temporary password</h2><p>Give this to {{ $person->name }} with their email address, {{ $person->email }}. They'll choose their own password when they sign in. It won't be shown again.</p><p class="pw"><code>{{ session('temp_password') }}</code><button type="button" class="btn ghost sm" data-copy="{{ session('temp_password') }}">Copy</button></p></section>
@endif
<form method="post" action="{{ $person->exists ? route('team.update', $person->id) : route('team.store') }}" class="panel form after">@csrf @if ($person->exists) @method('put') @endif
    <div class="grid2">
        <x-field label="Name" name="name"><input name="name" required maxlength="120" value="{{ old('name', $person->name) }}"></x-field>
        <x-field label="Email" name="email">@if ($person->exists)<input value="{{ $person->email }}" disabled>@else<input type="email" name="email" required maxlength="190" value="{{ old('email') }}">@endif</x-field>
        <x-field label="Job title" name="job_title" optional><input name="job_title" maxlength="120" value="{{ old('job_title', $person->job_title) }}"></x-field>
        <x-field label="Hours a week for project work" name="weekly_hours" hint="Used for the workload percentages."><input type="number" name="weekly_hours" min="0" max="80" step="0.5" required value="{{ old('weekly_hours', $person->weekly_hours + 0) }}"></x-field>
    </div>
    @if ($self)
        <p class="hint">You can't change your own role or switch off your own account.</p>
    @else
        <fieldset class="roles"><legend>Role</legend>@foreach ($roles as $k => $r)<label class="check"><input type="radio" name="role" value="{{ $k }}" required @checked(old('role', $person->role) === $k)><span><b>{{ $r['label'] }}</b><small>{{ $r['summary'] }}</small></span></label>@endforeach @error('role')<span class="err">{{ $message }}</span>@enderror</fieldset>
        @if ($person->exists)<input type="hidden" name="is_active" value="0"><label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $person->is_active))><span><b>Can sign in</b><small>Switch this off when someone leaves. Their work and history stay.@if (! empty($has)) <b>{{ $person->name }} has {{ $has }} open {{ Str::plural('task', $has) }}.</b> {{ $person->is_active ? 'After you switch this off, they count as work nobody has on Workload and Overview until you give them to someone.' : 'They count as work nobody has until you give them to someone.' }}@endif</small></span></label>@endif
    @endif
    <footer><a class="btn ghost" href="{{ route('team.index') }}">Cancel</a><button class="btn">{{ $person->exists ? 'Save' : 'Create account' }}</button></footer>
</form>
@if ($person->exists && ! $self)
    <form method="post" action="{{ route('team.reset', $person->id) }}" class="panel form aside-act" data-confirm="Reset {{ $person->name }}'s password? They'll be signed out everywhere and two-step sign-in will be turned off.">@csrf<div><h2>Reset password</h2><p class="hint">For a forgotten password or a lost phone. Creates a temporary password, turns off two-step sign-in and signs them out everywhere.</p></div><button class="btn ghost">Reset password</button></form>
@endif
@endsection
