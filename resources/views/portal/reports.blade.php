@extends('layouts.portal')
@section('title', 'Reports')
@section('content')
<div class="head"><div><h1>Reports</h1></div></div>
<section class="panel">@if ($reports->isEmpty())<p class="empty">Reports we share with you show here.</p>@else<ul class="plain wide">@foreach ($reports as $s)<li><a href="{{ route('portal.report', $s->id) }}">{{ $s->title }}</a><small>{{ \App\Support\Dates::stamp($s->created_at) }}</small></li>@endforeach</ul>@endif</section>
@include('partials.pages', ['paginator' => $reports])
@endsection
