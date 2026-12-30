@extends('layouts.app')
@section('title', 'Settings')
@section('content')
@php($bad = $late || $failed)
<div class="head"><h1>Settings</h1></div>
<div class="set">
@include('partials.settings-nav')
<div class="set-main">
<section class="panel lit job">
    <div>
        <h2>Scheduled job</h2>
        <p class="big">{{ $late ? 'Not running' : ($failed ? 'Had a problem' : 'Running') }}</p>
        <p>It creates recurring tasks, sends alerts and the morning email. Last ran: {{ \App\Support\Dates::stamp($ran) }}.</p>
        @if ($failed)<p class="note">{{ $failed }}</p>@endif
    </div>
    @if ($late)<div class="fix"><p>In hPanel, open Advanced, then Cron Jobs, and add this to run every 5 minutes:</p><code>{{ $cron }}</code><button type="button" class="btn ghost sm" data-copy="{{ $cron }}">Copy</button></div>
    @else<dl><div><dt>Morning email</dt><dd>{{ $briefing }}</dd></div><div><dt>Time zone</dt><dd>{{ $zone }}</dd></div><div><dt>Largest file</dt><dd>{{ config('teams.upload_max_mb') }} MB</dd></div></dl>@endif
</section>
<section class="panel sects">
    <div class="sect">
        <div class="about"><h2>Email <x-switched :on="$mail" /></h2><p>Alerts that haven't been read, and each person's list in the morning.</p></div>
        <div>@if ($mail)<p>Sent from <b>{{ $from }}</b>.</p><form method="post" action="{{ route('settings.mail') }}">@csrf<button class="btn ghost sm">Send a test email to me</button></form>@else<p>Alerts still show under the bell. To email them too, add your Hostinger mailbox. SETUP.md has the steps.</p>@endif</div>
    </div>
    <div class="sect">
        <div class="about"><h2>Client sign-in <x-switched :on="$portal" /></h2><p>Clients follow their projects, approve work and send requests.</p></div>
        <div>@if ($portal)<p>A client can sign in once you create an account on their client page.</p><a class="btn ghost sm" href="{{ route('clients.index') }}">Open clients</a>@else<p>Every client account is refused. Set <code>TEAMS_CLIENT_PORTAL=true</code> to open it.</p>@endif</div>
    </div>
    <div class="sect">
        <div class="about"><h2>Claude for lists and notes <x-switched :on="$ai" /></h2><p>Helps read what people type in Clear your head.</p></div>
        <div><p>{{ $ai ? "Claude reads the notes. The built-in reader takes over if it doesn't answer." : 'The free built-in reader is used. An Anthropic API key lets Claude read long or messy notes.' }}</p></div>
    </div>
    <div class="sect">
        <div class="about"><h2>WhatsApp alerts <x-switched :on="$whatsapp" /></h2><p>Urgent alerts only, to people who ask for them.</p></div>
        <div><p>{{ $whatsapp ? 'Each person adds their number under Alerts.' : 'Needs a WhatsApp Business account with Meta. Sharing a task on WhatsApp yourself works without one.' }}</p></div>
    </div>
</section>
<p class="mute small">Passwords and keys are kept in the .env file on the server, never on this page.</p>
</div>
</div>
@endsection
