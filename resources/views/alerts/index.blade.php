@extends($layout)
@section('title', 'Alerts')
@section('content')
<div class="head"><div><h1>Alerts</h1><p class="lead">What changed in the work you're part of. {{ $me->email_alerts ? 'Anything you haven\'t read is also emailed to you.' : 'Emails are switched off in your account.' }}</p></div>
    @if ($alerts->contains(fn ($a) => ! $a->read_at))<form method="post" action="{{ route('alerts.read') }}">@csrf<button class="btn ghost">Mark all as read</button></form>@endif</div>
<section class="panel">
    @if ($alerts->isEmpty())<p class="empty">Nothing yet. You'll hear here when work is given to you, needs your review, or changes.</p>@else
    <ul class="alerts">@foreach ($alerts as $a)
        <li @class(['new' => ! $a->read_at])><a href="{{ route('alerts.open', $a->id) }}">{{ $a->title }}</a>@if ($a->is_urgent)<span class="tag late">Urgent</span>@endif @if ($a->body)<p>{{ $a->body }}</p>@endif<small>{{ \App\Support\Dates::stamp($a->created_at) }}</small></li>
    @endforeach</ul>@endif
</section>
{{ $alerts->links('partials.pages') }}
@endsection
