@extends('layouts.auth')
@section('title', 'Choose a password')
@section('content')
<h1>Choose a password</h1>
<p class="mute">{{ auth()->user()->must_change_password ? 'You signed in with a temporary password. Choose your own to continue.' : 'This signs you out everywhere else.' }}</p>
<form method="post" action="{{ route('password.update') }}">
    @csrf
    <x-field :label="auth()->user()->must_change_password ? 'Temporary password' : 'Current password'" name="current"><input type="password" name="current" required autofocus autocomplete="current-password"></x-field>
    @include('partials.password-fields')
    <button class="btn full">Save password<x-icon name="go" size="20" /></button>
</form>
@if (auth()->user()->must_change_password)
    <form method="post" action="{{ route('logout') }}">@csrf<button class="link">Sign out</button></form>
@else
    <p class="small"><a href="{{ route('account') }}">Back to your account</a></p>
@endif
@endsection
