@extends('layouts.auth')
@section('title', 'Sign in')
@section('content')
<h1>Sign in</h1>
<form method="post" action="{{ route('login') }}">
    @csrf
    <x-field label="Email" name="email"><input type="email" name="email" value="{{ old('email') }}" required autocomplete="username" @if (! old('email')) autofocus @endif></x-field>
    <x-field label="Password" name="password"><span class="peek"><input type="password" name="password" required autocomplete="current-password" @if (old('email')) autofocus @endif><button type="button" data-peek hidden aria-label="Show the password">Show</button></span></x-field>
    <button class="btn full">Sign in<x-icon name="go" size="20" /></button>
</form>
@endsection
@section('foot', 'Forgotten your password? Your admin can give you a temporary one. Clients can also ask their contact at Meriity.')
