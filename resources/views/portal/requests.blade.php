@extends('layouts.portal')
@section('title', 'Requests')
@section('content')
<div class="head"><div><h1>Requests</h1><p class="lead">Everything you've asked us for, and where it is.</p></div></div>
<nav class="tabs" aria-label="Requests"><a href="{{ route('portal.requests') }}" @if (! $closed) aria-current="page" @endif>Open {{ $counts[0] }}</a><a href="{{ route('portal.requests', ['show' => 'closed']) }}" @if ($closed) aria-current="page" @endif>Closed {{ $counts[1] }}</a></nav>
<section class="panel">@if ($requests->isEmpty())<p class="empty">{{ $closed ? 'Nothing closed yet.' : 'No open requests.' }} <a href="{{ route('portal.request.new') }}">Make a request</a></p>@else<ul class="tlist">@foreach ($requests as $i)@include('portal.request-row')@endforeach</ul>@endif</section>
@include('partials.pages', ['paginator' => $requests])
@endsection
