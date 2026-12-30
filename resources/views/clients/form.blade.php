@extends('layouts.app')
@section('title', $client->exists ? 'Edit client' : 'Add a client')
@section('content')
<div class="head"><h1>{{ $client->exists ? 'Edit client' : 'Add a client' }}</h1></div>
<form method="post" action="{{ $client->exists ? route('clients.update', $client->id) : route('clients.store') }}" class="split">@csrf @if ($client->exists) @method('put') @endif
    <div class="panel form">
    <x-field label="Company name" name="name"><input name="name" required maxlength="160" value="{{ old('name', $client->name) }}"></x-field>
    <div class="grid2">
        <x-field label="Contact person" name="contact_name" optional><input name="contact_name" maxlength="120" value="{{ old('contact_name', $client->contact_name) }}"></x-field>
        <x-field label="Contact email" name="contact_email" optional><input type="email" name="contact_email" maxlength="190" value="{{ old('contact_email', $client->contact_email) }}"></x-field>
        <x-field label="Contact phone" name="contact_phone" optional><input name="contact_phone" maxlength="40" value="{{ old('contact_phone', $client->contact_phone) }}"></x-field>
        <x-field label="Website" name="website" optional><input type="text" inputmode="url" autocapitalize="none" spellcheck="false" name="website" maxlength="300" placeholder="www.example.com" value="{{ old('website', $client->website) }}"></x-field>
    </div>
    <x-field label="Notes" name="notes" optional hint="For the team only."><textarea name="notes" rows="6" maxlength="10000">{{ old('notes', $client->notes) }}</textarea></x-field>
    </div>
    <aside><section class="panel form"><h2>Working with them</h2>
    <label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('_token') ? old('is_active') : $client->is_active)><span><b>Active client</b><small>You work with them now. If you stop, untick this: they can't be picked for new projects or requests, and their people can't sign in to the client portal. Past work stays, and you can tick it again.</small></span></label>
    <label class="check"><input type="checkbox" name="is_key" value="1" @checked(old('_token') ? old('is_key') : $client->is_key)><span><b>Key client</b><small>One of your most important clients. Their tasks are suggested a little earlier in My day. Due dates and priorities don't change.</small></span></label>
    </section>
    <footer><a class="btn ghost" href="{{ $client->exists ? route('clients.show', $client->id) : route('clients.index') }}">Cancel</a><button class="btn">{{ $client->exists ? 'Save client' : 'Add client' }}</button></footer></aside>
</form>
@endsection
