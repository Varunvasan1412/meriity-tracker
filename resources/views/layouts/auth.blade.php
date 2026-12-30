{{-- Sign-in pages are always dark and built from the opening of the Meriity website: the night city, a big statement, the navy form panel. --}}
<!doctype html>
<html lang="en-AU">
<head>@include('partials.head', ['dark' => true])</head>
<body @class(['auth', 'still' => $errors->any() || session('error')]) data-turbo="false">
@include('partials.city')
<a class="auth-brand" href="{{ route('home') }}" aria-label="Meriity Teams, front page"><x-logo aria-hidden="true" /><span>Teams</span></a>
<main class="auth-main">
    <div class="auth-card">@yield('content')@include('partials.flash')@hasSection('foot')<p class="auth-foot">@yield('foot')</p>@endif</div>
    <div class="say-big" data-say>
        <p><small>Projects, tasks and client requests</small>All in one <em>place.</em></p>
        <p hidden><small>Open it in the morning and</small>Know what to do <em>next.</em></p>
        <p hidden><small>No chasing, no guessing</small>See where work <em>stands.</em></p>
        <span class="dashes" aria-hidden="true"><i class="on"></i><i></i><i></i></span>
    </div>
    <x-clocks class="auth-clocks" />
</main>
</body>
</html>
