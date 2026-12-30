@extends('layouts.portal')
@section('title', $report->title)
@section('content')
<div class="head"><div><p class="crumb"><a href="{{ route('portal.reports') }}">Reports</a></p><h1>{{ $report->title }}</h1></div><div class="acts"><a class="btn ghost" href="{{ route('portal.report.pdf', $report->id) }}">Download PDF</a></div></div>
@include('reports.client-body')
@endsection
