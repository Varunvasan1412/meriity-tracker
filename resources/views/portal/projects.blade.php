@extends('layouts.portal')
@section('title', 'Projects')
@section('content')
<div class="head"><div><h1>Projects</h1></div></div>
<section class="panel">@forelse ($projects as $p)@include('portal.project-row')@empty<p class="empty">Your projects show here once they start.</p>@endforelse</section>
@endsection
