@extends('layouts.portal')
@section('title', 'Home')
@section('content')
@php($count = $approvals->count() + $questions->count())
@php($stamp = fn ($at) => \App\Support\Dates::stamp($at))
<div class="bento">
    <section class="panel lit w5">
        <h1><span class="sr">Waiting for you: </span>{{ $count }}</h1>
        <p class="say">Hello {{ Str::before($me->name, ' ') }}. {{ $count ? ($count === 1 ? 'One thing needs your answer.' : $count.' things need your answer.') : "Nothing needs your answer. We'll tell you when something does." }}</p>
        @if ($count)
            <ul class="asks">
                @foreach ($approvals as $a)<li><a href="{{ route('portal.approval', $a->id) }}"><span><b>{{ $a->title }}</b><small>{{ $a->status === 'clarify' ? 'You asked a question' : 'Please approve' }} · {{ $a->project->name }}</small></span><x-icon name="chev" /></a></li>@endforeach
                @foreach ($questions as $q)<li><a href="{{ route('portal.request', $q->id) }}"><span><b>{{ $q->title }}</b><small>We need more information</small></span><x-icon name="chev" /></a></li>@endforeach
            </ul>
        @endif
    </section>
    <section class="panel w7">
        <header><h2>Your projects</h2><a href="{{ route('portal.projects') }}">All projects</a></header>
        @forelse ($projects as $p)@include('portal.project-row', ['p' => $p])@empty<p class="empty">Nothing is running at the moment.</p>@endforelse
    </section>
    @if ($updates->isNotEmpty())
        <section class="panel w5"><header><h2>News from Meriity</h2></header>@include('portal.updates')</section>
    @endif
    <section @class(['panel', 'w7' => $updates->isNotEmpty(), 'w12' => $updates->isEmpty()])>
        <header><h2>Your open requests</h2><a href="{{ route('portal.requests') }}">All requests</a></header>
        @if ($requests->isEmpty())<p class="empty">No open requests. Found something wrong, or want something new? <a href="{{ route('portal.request.new') }}">Tell us</a>.</p>
        @else<ul class="tlist">@foreach ($requests as $i)@include('portal.request-row')@endforeach</ul>@endif
    </section>
    <section class="panel w6"><header><h2>Finished lately</h2></header>
        @if ($done->isEmpty())<p class="empty">Work we finish shows here for two weeks.</p>
        @else<ul class="plain">@foreach ($done as $t)<li><a href="{{ route('portal.work', $t->id) }}">{{ $t->title }}</a><small>{{ $t->completed_at->copy()->setTimezone(config('teams.timezone'))->format('j M') }}</small></li>@endforeach</ul>@endif
    </section>
    <section class="panel w6"><header><h2>Coming up</h2>@if ($report)<a href="{{ route('portal.report', $report->id) }}">Latest report</a>@endif</header>
        @if ($next->isEmpty())<p class="empty">No dates to show yet.</p>
        @else<ul class="plain">@foreach ($next as $t)<li><a href="{{ route('portal.work', $t->id) }}">{{ $t->title }}</a><small>{{ $t->due_date->format('D j M') }}</small></li>@endforeach</ul>@endif
    </section>
</div>
@endsection
