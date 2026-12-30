@extends('layouts.app')
@section('title', $report->title)
@section('content')
<div class="head"><div><p class="crumb"><a href="{{ route('reports.client', ['client' => $report->organization_id]) }}">Reports for {{ $report->organization->name }}</a></p><h1>{{ $report->title }}</h1><p class="lead">As it was on {{ \App\Support\Dates::stamp($report->created_at) }}.</p></div>
    <div class="acts"><form method="post" action="{{ route('reports.unshare', $report->id) }}" data-confirm="Remove this report? The client won't be able to open it any more.">@csrf @method('delete')<button class="btn ghost">Remove</button></form><a class="btn" href="{{ route('reports.saved-pdf', $report->id) }}">Download PDF</a></div></div>
@include('reports.client-body')
@endsection
