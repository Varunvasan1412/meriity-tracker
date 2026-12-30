@php($u = auth()->user())
<nav class="set-nav" aria-label="Settings">
    <p>You</p>
    <a href="{{ route('account') }}#profile">Profile</a>
    <a href="{{ route('account') }}#alerts">Alerts</a>
    @unless ($u->isClient())<a href="{{ route('account') }}#calendar">Calendar</a>@endunless
    <a href="{{ route('account') }}#two-step">Two-step sign-in</a>
    <a href="{{ route('account') }}#password">Password</a>
    @if ($u->allows('admin'))
        <p>Everyone</p>
        <a href="{{ route('settings') }}" @if (request()->routeIs('settings')) aria-current="page" @endif>What's running</a>
        <a href="{{ route('team.index') }}">Team and roles</a>
        <a href="{{ route('security-log') }}">Security log</a>
    @endif
</nav>
