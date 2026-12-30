{{-- What anyone who isn't signed in sees first. Built from the website's own parts, like the sign-in pages. The boards are
     small working models of this app's pages, with made-up names. resources/landing/day.ts moves them; DESIGN.md has the details. --}}
<!doctype html>
<html lang="en-AU">
<head>
@include('partials.head', ['dark' => true])
<meta name="description" content="Projects, approvals and requests in one place, for Meriity's clients and the team working for them.">
<meta property="og:title" content="Meriity Teams"><meta property="og:description" content="Projects, approvals and requests in one place, for Meriity's clients and the team working for them."><meta property="og:image" content="{{ asset('brand/share.jpg') }}">
<link rel="stylesheet" href="{{ asset('css/landing.css') }}?v={{ @filemtime(public_path('css/landing.css')) }}">
<script src="{{ asset('js/landing.js') }}?v={{ @filemtime(public_path('js/landing.js')) }}" defer></script>
</head>
<body class="land" data-turbo="false">
<a class="skip" href="#main">Skip to the content</a>
<header class="land-top">
    <a class="land-brand" href="{{ route('home') }}" aria-label="Meriity Teams"><x-logo aria-hidden="true" /><span>Teams</span></a>
    <nav aria-label="On this page"><a href="#request">How it works</a><a href="#reports">For clients</a><a href="#for-team">For our team</a></nav>
    <a class="btn" href="{{ route('login') }}">Sign in</a>
</header>

<main id="main">
<section class="opening">
    <h1>Your Meriity projects, <br>all in one app.</h1>
    <p class="op-say">Send a request, see what's being done and approve it. Our team works in the same place.</p>
    <div class="go"><a class="btn" href="{{ route('login') }}">Sign in<x-icon name="go" size="18" /></a><a class="btn ghost" href="#request">See how it works</a></div>
    <div class="op-roof">
        <div class="op-app" data-op-app>
            <header><x-logo aria-hidden="true" /><b>Example Law</b><p aria-hidden="true"><i class="on">Home</i><i>Requests</i><i>Projects</i><i>Reports</i></p><span class="face" aria-hidden="true">DF</span></header>
            <div class="op-grid">
                <div class="op-box op-main"><strong>Website redesign</strong><span class="w-ring"><svg viewBox="0 0 36 36" aria-hidden="true"><circle cx="18" cy="18" r="15.915" /><circle cx="18" cy="18" r="15.915" pathLength="100" /></svg><b data-op-share>66%</b></span><p><span data-op-count>33</span> of 50 done<br>Due 16 January</p></div>
                <div class="op-box op-ask"><small>Waiting for you</small><strong>Online booking page</strong><p aria-live="polite" data-op-said>Look it over, then approve it or ask for a change.</p><div class="two"><button type="button" class="yes">Approve</button><button type="button" class="no">Ask for a change</button></div></div>
                <div class="op-box op-now"><small>Being worked on</small><ul><li><span class="face" aria-hidden="true">LN</span><b>Service page copy</b><i></i></li><li><span class="face" aria-hidden="true">JP</span><b>Contact form</b><i></i></li><li><span class="face" aria-hidden="true">ML</span><b>Launch checklist</b><i></i></li></ul></div>
            </div>
        </div>
    </div>
</section>

<section class="pull" id="interruptions" data-pull><div class="pull-stage">
    <svg class="pull-mark" viewBox="12.8 20 87.9 85.9" aria-hidden="true"><path d="M12.8 45.5 12.8 66 56.75 41.2 100.7 66 100.7 45.5 56.75 20Z"/><path d="M12.8 75.4 12.8 87.5 19.6 91.6 56.75 70.6 93.9 91.6 100.7 87.5 100.7 75.4 56.75 49.4Z"/><path d="M27.8 96.3 44.5 105.9 47.4 105.9 56.75 100.6 66.1 105.9 69 105.9 85.7 96.3 56.75 79.4Z"/></svg>
    <h2><span>Small questions keep <br>pulling you away </span><span>from the work <br>you're good at.</span></h2>
    <ul class="pull-asks"><li>Who's working on this?</li><li>Where's the latest file?</li><li>Did they approve it?</li><li>Any news?</li><li>What should I do first?</li><li>Which email was that in?</li><li>Can you send it again?</li><li>Is it still morning in Melbourne?</li><li>Who said they'd do it?</li></ul>
    <p class="pull-end">Meriity Teams has the answers</p>
</div></section>

<section class="day">
<div class="intro"><p class="fill" data-fill>Meriity Teams keeps every task, request and approval in one place, so nobody has to ask where things are.</p></div>
<ol class="how" id="request">
    <li><h3>Ask in your own words</h3><p>Say what you need and send it. You can always see which step it has reached.</p></li>
    <li><h3>Someone picks it up</h3><p>It joins their day, in order of what is due and who is waiting.</p></li>
    <li><h3>You have the last word</h3><p>Look over the finished work, then approve it or ask for a change.</p></li>
</ol>

<div class="questions" id="reports" data-questions><div class="hold">
    <h2>The questions you'd normally <br>call us about.</h2>
    <ol>
    <li class="on" data-q><h3><button type="button">What's been finished?</button></h3><div class="m-say"><p>Every finished piece of work, with the day it was done.</p></div>
        <div class="m-board ice"><div class="sheet-ui w-done"><header><span class="w-ring"><svg viewBox="0 0 36 36" aria-hidden="true"><circle cx="18" cy="18" r="15.915" /><circle cx="18" cy="18" r="15.915" pathLength="100" /></svg><b>66%</b></span><div><strong>Website redesign</strong><small>33 of 50 done</small></div></header>
            <ul><li>Home page design<time>22 Dec</time></li><li>Service page layouts<time>19 Dec</time></li><li>Photos chosen<time>17 Dec</time></li><li>Wireframes<time>12 Dec</time></li></ul></div></div></li>
    <li data-q><h3><button type="button">What are you working on now?</button></h3><div class="m-say"><p>Who is on what today, and how far along it is.</p></div>
        <div class="m-board navy"><div class="w-now"><div class="sheet-ui"><span class="face">ML</span><div><strong>Online booking</strong><small>Marcus Lee</small></div><b>80%</b><i></i></div><div class="sheet-ui"><span class="face">LN</span><div><strong>Service page copy</strong><small>Leah Nolan</small></div><b>55%</b><i></i></div><div class="sheet-ui"><span class="face">JP</span><div><strong>Contact form</strong><small>Jo Park</small></div><b>30%</b><i></i></div></div></div></li>
    <li data-q><h3><button type="button">When will it be finished?</button></h3><div class="m-say"><p>The plan and the due date, always up to date. Drag the line to look ahead.</p></div>
        <div class="m-board coral"><div class="sheet-ui w-when" data-when><header><strong data-by>By 16 January</strong><small data-then>All 50 pieces done</small></header>
            <div class="plan"><p aria-hidden="true"><span>Dec</span><span>Jan</span></p><ol><li>Design</li><li>Build</li><li>Content</li><li>Testing</li><li>Live</li></ol><b class="line" aria-hidden="true"></b><label><span class="m-sr">Look ahead in the plan</span><input type="range" min="0" max="45" value="45"></label></div></div></div></li>
    <li data-q><h3><button type="button">What do you need from me?</button></h3><div class="m-say"><p>Anything waiting for you comes first. Answer it in one press.</p></div>
        <div class="m-board blush"><div class="sheet-ui w-need" data-need><div class="shot" aria-hidden="true"><strong>Book a time</strong><p><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></p><span>Continue</span></div><strong>Online booking page</strong><small aria-live="polite" data-said>Ready for you to check</small><div class="two"><button type="button" class="yes">Approve</button><button type="button" class="no">Ask for a change</button></div></div></div></li>
    <li data-q><h3><button type="button">Can I have it in writing?</button></h3><div class="m-say"><p>A clear progress report, made from the work itself. Read it here or download the PDF.</p></div>
        <div class="m-board stone"><div class="sheet-ui w-report"><header><x-logo /><small>December report</small></header><strong>Website redesign</strong><dl><div><dd>33</dd><dt>finished</dt></div><div><dd>12</dd><dt>in progress</dt></div><div><dd>5</dd><dt>to start</dt></div></dl><p class="cols-chart" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i><i></i></p><p class="lines" aria-hidden="true"><i></i><i></i><i></i></p></div></div></li>
    </ol>
</div></div>

<div class="cal" id="calendar" data-cal><div class="cal-hold">
    <h2 class="cal-a">Your dates shouldn't <br>live in five places.</h2>
    <ul class="cal-notes">
        <li data-to="16"><small>Email</small><p>“Can we go live on the 14th?”</p></li>
        <li data-to="12"><small>Spreadsheet</small><p>Booking form, row 41</p></li>
        <li data-to="16"><small>Chat</small><p>“Let's make it the 16th.”</p></li>
        <li data-to="6"><small>Notebook</small><p>Photos on Wednesday?</p></li>
        <li data-to="29"><small>Memory</small><p>The January report</p></li>
        <li class="cal-fig"><b>5</b>places to check</li>
        <li class="cal-fig">and which one <br>is right?</li>
    </ul>
    <h2 class="cal-b">One calendar. <br>Move a date, everyone sees it.</h2>
    @php($tasks = [6 => ['Photo shoot', 'ice'], 7 => ['Home page text', ''], 12 => ['Booking form', 'navy'], 14 => ['Test on phones', ''], 16 => ['Go live', 'coral'], 18 => ['Team review', ''], 21 => ['Search set-up', 'blush'], 26 => ['Staff training', ''], 29 => ['January report', 'ice']])
    <ol class="cal-days" aria-label="January 2027">
        @foreach (range(4, 31) as $n)<li data-date="{{ $n }}"><span>{{ ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][($n - 4) % 7] }} <b>{{ $n }}</b></span>@isset($tasks[$n])<button type="button" class="cal-task {{ $tasks[$n][1] ? 'cal-'.$tasks[$n][1] : '' }}">{{ $tasks[$n][0] }}</button>@endisset</li>
        @endforeach
    </ol>
    <p class="cal-say" aria-live="polite" data-cal-say>Try it: drag a task to another day.</p>
</div></div>

<div class="crew" id="for-team"><h2>And for the team <br>doing the work.</h2>
    <div class="trio">
    <article><div class="w-head" aria-hidden="true"><p data-jot>Fix the contact form tomorrow, urgent</p><div class="sheet-ui"><span class="dot"></span><strong>Fix the contact form</strong><span class="m-chip red">Urgent</span><span class="m-chip">Tomorrow</span></div></div><h3>Write it down, it becomes a task</h3><p>Type what's on your mind. We find the date, the project and how urgent it is.</p></article>
    <article><div class="w-order" aria-hidden="true"><div class="sheet-ui"><span class="dot"></span>Write the launch email</div><div class="sheet-ui"><span class="dot"></span>Check the photos</div><div class="sheet-ui"><span class="dot"></span>Fix the contact form<span class="m-chip red">Due today</span></div></div><h3>The day puts itself in order</h3><p>What's due, what's urgent and who is waiting decide what comes first.</p></article>
    <article><div class="w-clocks"><x-clocks /></div><h3>Two cities, one working day</h3><p>India and Melbourne side by side, so nobody works out the time difference.</p></article>
    </div>
</div>
</section>

<section class="arrival" id="end">
    <h2>Pick up where <br>you left off.</h2>
    <div class="go"><a class="btn" href="{{ route('login') }}">Sign in<x-icon name="go" size="18" /></a></div>
</section>

<section class="help"><div class="wrap">
    <h2>No sign-in yet?</h2>
    <dl><div><dt>You're a client</dt><dd>Ask your contact at Meriity, email <a href="mailto:info@meriity.com">info@meriity.com</a> or call <a href="tel:+61391115776">03 9111 5776</a>.</dd></div>
    <div><dt>You're new to the team</dt><dd>Your admin will make your account and give you a first password.</dd></div></dl>
</div></section>
</main>

<footer class="land-foot"><div class="wrap">
    <x-logo /><p>© {{ \App\Support\Dates::now()->format('Y') }} Meriity Pty Ltd</p>
    <nav aria-label="Meriity website"><a href="https://www.meriity.com/">meriity.com</a><a href="https://www.meriity.com/privacy/">Privacy policy</a><a href="https://www.meriity.com/terms/">Terms</a></nav>
</div></footer>
</body>
</html>
