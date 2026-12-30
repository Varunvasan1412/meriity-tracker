@extends('layouts.portal')
@section('title', 'People')
@section('content')
<div class="head"><div><h1>People</h1><p class="lead">Who at {{ $org->name }} can sign in.</p></div></div>
@include('clients.people', ['base' => 'portal.people', 'args' => []])
@endsection
