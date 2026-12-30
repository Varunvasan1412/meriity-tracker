@extends('layouts.auth')
@section('title', 'Enter your code')
@section('content')
<h1>Enter your code</h1>
<p class="mute">Open your authenticator app and type the 6-digit code for Meriity Teams.</p>
<form method="post" action="{{ route('login.code') }}">
    @csrf
    <x-field label="Code" name="code" hint="Lost your phone? Use a recovery code instead."><input name="code" required autofocus autocomplete="one-time-code" inputmode="text" maxlength="12" class="code"></x-field>
    <button class="btn full">Continue<x-icon name="go" size="20" /></button>
</form>
<p class="small"><a href="{{ route('login') }}">Start again</a></p>
@endsection
