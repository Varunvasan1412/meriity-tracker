@extends('layouts.auth')
@section('title', 'Set up')
@section('content')
<h1>Set up Meriity Teams</h1>
@if ($open)
    <p class="mute">Create the first account. It will be the owner, with access to everything.</p>
    <form method="post" action="{{ route('setup') }}">
        @csrf
        <x-field label="Setup key" name="setup_key" hint="The installer printed this."><input name="setup_key" required autocomplete="off"></x-field>
        <x-field label="Your name" name="name"><input name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name"></x-field>
        <x-field label="Email" name="email"><input type="email" name="email" value="{{ old('email') }}" required autocomplete="username"></x-field>
        @include('partials.password-fields')
        <button class="btn full">Create the owner account<x-icon name="go" size="20" /></button>
    </form>
@else
    <p>Setup is switched off. Add a long random phrase as <code>TEAMS_SETUP_KEY</code> in <code>.env</code>, run <code>php artisan config:cache</code>, and reload this page.</p>
@endif
@endsection
