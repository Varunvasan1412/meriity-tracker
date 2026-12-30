<!doctype html>
<html lang="en-AU" @if ($light) data-theme="light" @endif>
<head>@include('partials.head')</head>
<body class="app portal">
@php($nav = array_values(array_filter([
    ['portal.home', 'Home', 'overview', 'portal.home', $waiting],
    ['portal.projects', 'Projects', 'projects', ['portal.project*', 'portal.work']],
    ['portal.requests', 'Requests', 'issues', 'portal.request*'],
    ['portal.reports', 'Reports', 'report', 'portal.report*'],
    $me->role === 'client_admin' ? ['portal.people', 'People', 'team', 'portal.people'] : null,
])))
<a class="skip" href="#main">Skip to content</a>
<header class="top">
    <a href="{{ route('portal.home') }}" class="brand"><img src="{{ asset('brand/meriity-logo.svg') }}" alt="Meriity" width="84" height="26"><span>{{ $me->organization->name }}</span></a>
    <nav class="nav" aria-label="Main">
        @foreach ($nav as $i)<a href="{{ route($i[0]) }}" @if (request()->routeIs($i[3])) aria-current="page" @endif><x-icon :name="$i[2]" size="16" />{{ $i[1] }}@if (! empty($i[4]))<span class="n">{{ $i[4] }}<span class="sr"> waiting for you</span></span>@endif</a>@endforeach
    </nav>
    <div class="top-end">
        <a class="round" href="{{ route('alerts') }}" aria-label="Alerts{{ $unread ? ", $unread new" : '' }}"><x-icon name="bell" />@if ($unread)<span class="n" aria-hidden="true">{{ min($unread, 99) }}</span>@endif</a>
        <a class="btn" href="{{ route('portal.request.new') }}" aria-label="New request"><x-icon name="plus" /><span>New request</span></a>
        <details class="me">
            <summary aria-label="Your menu"><x-avatar :user="$me" /></summary>
            <div class="menu">
                <p><b>{{ $me->name }}</b><small>{{ $me->organization->name }}</small></p>
                <a href="{{ route('account') }}" @if (request()->routeIs('account')) aria-current="page" @endif><x-icon name="team" />Your account</a>
                <button type="button" data-theme-switch><x-icon name="light" /><span>{{ $light ? 'Use the dark look' : 'Use the light look' }}</span></button>
                <form method="post" action="{{ route('logout') }}" data-turbo="false">@csrf<button><x-icon name="out" />Sign out</button></form>
            </div>
        </details>
    </div>
</header>
<main id="main">
    @include('partials.flash')
    @yield('content')
</main>
<nav class="dock" aria-label="Main, small screens">
    @foreach ($nav as $i)<a href="{{ route($i[0]) }}" @if (request()->routeIs($i[3])) aria-current="page" @endif><x-icon :name="$i[2]" size="21" />{{ $i[1] }}@if (! empty($i[4]))<span class="n" aria-hidden="true">{{ $i[4] }}</span>@endif</a>@endforeach
</nav>
</body>
</html>
