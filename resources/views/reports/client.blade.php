@extends('layouts.app')
@section('title', 'Report for a client')
@section('content')
<div class="head"><div><p class="crumb"><a href="{{ route('reports') }}">Reports</a></p><h1>{{ $org ? $org->name : 'Report for a client' }}</h1><p class="lead">Only work marked client-visible, without staff names or internal notes. This is exactly what they'll get.</p></div></div>
@include('reports.filters', ['action' => route('reports.client')])
@if (! $r)<section class="panel"><p class="empty">Choose a client to see their report.</p></section>
@else
    @if ($only)<div class="flash">This covers {{ $only }}, the {{ $org->name }} work you can open. The client may have other projects.</div>@endif
    @include('reports.client-body')
    <form method="post" action="{{ route('reports.share') }}" class="panel form after">@csrf
        <input type="hidden" name="client" value="{{ $org->id }}"><input type="hidden" name="project" value="{{ $project?->id }}"><input type="hidden" name="from" value="{{ $f['from'] }}"><input type="hidden" name="to" value="{{ $f['to'] }}">
        <h2>Share it</h2><p>A copy is kept as it is today. The client sees it in their portal, and you can download it as a PDF.</p>
        <x-field label="A few words to go with it" name="note" optional><textarea name="note" rows="3" maxlength="2000">{{ old('note') }}</textarea></x-field>
        <footer><button class="btn">Share with {{ $org->name }}</button></footer>
    </form>
    @if ($saved->isNotEmpty())<section class="panel"><header><h2>Already shared</h2></header><ul class="plain">@foreach ($saved as $s)<li><a href="{{ route('reports.saved', $s->id) }}">{{ $s->title }}</a><small>{{ $s->user?->name }}, {{ \App\Support\Dates::stamp($s->created_at) }}</small></li>@endforeach</ul></section>@endif
@endif
@endsection
