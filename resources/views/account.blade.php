@extends($layout)
@section('title', 'Your account')
@section('content')
@php($u = auth()->user())
<div class="head"><h1>Settings</h1></div>
<div class="set">
@include('partials.settings-nav')
<div class="set-main">
<section class="panel lit who">
    <span class="av av-big">{{ $u->initials() }}</span>
    <div><p class="name">{{ $u->name }}</p><p>{{ $u->email }}</p></div>
    <dl><div><dt>Role</dt><dd>{{ $u->roleLabel() }}</dd></div><div><dt>Two-step sign-in</dt><dd>{{ $u->hasTwoFactor() ? 'On' : 'Off' }}</dd></div></dl>
</section>
<section class="panel sect" id="profile">
    <div class="about"><h2>Profile</h2><p>{{ $u->isClient() ? 'How the Meriity team sees you.' : 'How your name appears on tasks and comments.' }}</p></div>
    <form method="post" action="{{ route('account.update') }}">@csrf @method('patch')
        <x-field label="Name" name="name"><input name="name" required maxlength="120" value="{{ old('name', $u->name) }}" autocomplete="name"></x-field>
        <x-field label="Job title" name="job_title" optional><input name="job_title" maxlength="120" value="{{ old('job_title', $u->job_title) }}"></x-field>
        <button class="btn">Save profile</button>
    </form>
</section>
<section class="panel sect" id="alerts">
    <div class="about"><h2>Alerts</h2><p>Everything shows under the bell. {{ $mailOn ? "What you haven't read is emailed too." : 'Emails start once the mailbox is set up.' }}</p></div>
    <form method="post" action="{{ route('account.alerts') }}">@csrf @method('patch')
    <label class="check flip"><input type="checkbox" name="email_alerts" value="1" @checked($u->email_alerts)><span><b>Email me</b><small>{{ $u->isClient() ? 'Replies, approvals and changes to your requests.' : 'Work given to you, reviews, comments, and your list each morning.' }}</small></span></label>
    @if ($whatsAppOn)
        <label class="check flip"><input type="checkbox" name="whatsapp_alerts" value="1" @checked($u->whatsapp_alerts)><span><b>WhatsApp me when it's urgent</b><small>Critical work only.</small></span></label>
        <x-field label="WhatsApp number" name="phone" optional><input name="phone" type="tel" maxlength="24" value="{{ old('phone', $u->phone) }}" placeholder="+91 98765 43210" autocomplete="tel"></x-field>
    @endif
        <button class="btn ghost">Save alerts</button>
    </form>
</section>
@unless ($u->isClient())
<section class="panel sect" id="calendar">
    <div class="about"><h2>Calendar</h2><p>{{ $u->calendar_key ? 'Anyone who has this address can see your task names and dates, so keep it to yourself. Google can take some hours to show a change.' : 'Shows the tasks you do or review in Google Calendar, Outlook or Apple Calendar. Nothing can be changed from there.' }}</p></div>
    <div>
    @if ($u->calendar_key)
        @php($feed = route('calendar', $u->calendar_key))
        <p><code>{{ $feed }}</code></p>
        <div class="acts"><a class="btn ghost sm" href="https://calendar.google.com/calendar/render?cid={{ urlencode(preg_replace('~^https?~', 'webcal', $feed)) }}" target="_blank" rel="noopener noreferrer">Add to Google Calendar</a><button type="button" class="btn ghost sm" data-copy="{{ $feed }}">Copy the address</button>
            <form method="post" action="{{ route('calendar.create') }}">@csrf<button class="btn ghost sm">Make a new address</button></form><form method="post" action="{{ route('calendar.destroy') }}">@csrf @method('delete')<button class="btn ghost sm">Turn it off</button></form></div>
    @else
        <form method="post" action="{{ route('calendar.create') }}">@csrf<button class="btn ghost">Create my calendar address</button></form>
    @endif
    </div>
</section>
@endunless
<section class="panel sect" id="two-step">
    <div class="about"><h2>Two-step sign-in</h2><p>{{ $u->hasTwoFactor() ? "You're asked for a code from your authenticator app each time you sign in." : "Asks for a 6-digit code from your phone, so a stolen password isn't enough." }}</p>@if (! $u->hasTwoFactor() && $u->allows('manage'))<p class="ask">Please turn this on. Your role can reach client information.</p>@endif</div>
    <div>
    @if ($codes)
        <div class="flash ok">Two-step sign-in is on.</div>
        <p><b>Save these recovery codes now.</b> Each works once if you lose your phone. They won't be shown again.</p><p class="codes">@foreach ($codes as $c)<code>{{ $c }}</code>@endforeach</p><button type="button" class="btn ghost sm" data-copy="{{ implode("\n", $codes) }}">Copy all</button>
    @elseif ($u->hasTwoFactor())
        <form method="post" action="{{ route('two-step.off') }}" class="inline">@csrf @method('delete')<x-field label="Your password" name="password"><input type="password" name="password" required autocomplete="current-password"></x-field><button class="btn ghost">Turn it off</button></form>
    @elseif ($secret)
        <ol class="steps"><li>Scan this with Google Authenticator, Microsoft Authenticator or 1Password.<div class="qr" data-qr="{{ $uri }}"></div><small>Can't scan? Type this key: <code>{{ $secret }}</code></small></li><li>Type the 6-digit code it shows.
            <form method="post" action="{{ route('two-step.confirm') }}" class="inline">@csrf<x-field label="Code" name="code"><input name="code" required inputmode="numeric" maxlength="7" autocomplete="one-time-code" class="code"></x-field><button class="btn">Turn it on</button></form></li></ol>
        <script src="{{ asset('js/qr.js') }}" defer></script>
    @else
        <form method="post" action="{{ route('two-step.start') }}" class="inline">@csrf<x-field label="Your password" name="password"><input type="password" name="password" required autocomplete="current-password"></x-field><button class="btn">Set it up</button></form>
    @endif
    </div>
</section>
<section class="panel sect" id="password">
    <div class="about"><h2>Password</h2><p>Changing it signs you out everywhere else.</p></div>
    <div><a class="btn ghost" href="{{ route('password.edit') }}">Change password</a></div>
</section>
</div>
</div>
@endsection
