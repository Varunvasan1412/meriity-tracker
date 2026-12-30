<!doctype html>
<html lang="en-AU" @if ($light) data-theme="light" @endif>
<head>@include('partials.head')</head>
<body class="app">
@php($nav = array_values(array_filter([
    $me->allows('assign') ? ['overview', 'Overview', 'overview', 'overview'] : null,
    ['my-day', 'My day', 'day', 'my-day'],
    ['projects.index', 'Projects', 'projects', 'projects.*'],
    ['tasks.index', 'Tasks', 'tasks', 'tasks.*'],
    ['issues.index', 'Requests', 'issues', 'issues.*', ...$requests],
    ['clients.index', 'Clients', 'clients', 'clients.*'],
    ['reports', 'Reports', 'report', 'reports*'],
])))
@php($more = array_values(array_filter([
    $me->allows('assign') ? ['workload', 'Workload', 'load'] : null,
    ['activity', 'Activity', 'activity'],
    $me->allows('owners') ? ['work-list', 'Master list', 'tasks'] : null,
    $me->allows('admin') ? ['team.index', 'Team', 'team'] : null,
    $me->allows('admin') ? ['security-log', 'Security log', 'lock'] : null,
    $me->allows('admin') ? ['settings', 'Settings', 'gear'] : null,
])))
@php($keys = ['my-day' => 'M', 'projects.index' => 'P', 'tasks.index' => 'T', 'issues.index' => 'R'])
@php($dock = array_slice($nav, 0, 5))
<a class="skip" href="#main">Skip to content</a>
<header class="top">
    <a href="{{ route('home') }}" class="brand"><img src="{{ asset('brand/meriity-logo.svg') }}" alt="Meriity" width="84" height="26"><span>Teams</span></a>
    <nav class="nav" data-live="nav" aria-label="Main">
        @foreach ($nav as $i)
            <a href="{{ route($i[0]) }}" @if (request()->routeIs($i[3])) aria-current="page" @endif @isset($keys[$i[0]]) data-key="{{ strtolower($keys[$i[0]]) }}" aria-keyshortcuts="{{ $keys[$i[0]] }}" @endisset><x-icon :name="$i[2]" size="16" />{{ $i[1] }}@if (! empty($i[4]))<span class="n">{{ $i[4] }}<span class="sr"> {{ $i[5] }}</span></span>@endif @isset($keys[$i[0]])<kbd aria-hidden="true">{{ $keys[$i[0]] }}</kbd>@endisset</a>
        @endforeach
    </nav>
    <div class="top-end">
        <form action="{{ route('tasks.index') }}" class="find" role="search"><x-icon name="search" /><input type="search" name="q" value="{{ request()->routeIs('tasks.index') && is_string(request('q')) ? request('q') : '' }}" placeholder="Find a task" aria-label="Find a task by name or number" aria-keyshortcuts="/"><kbd aria-hidden="true">/</kbd><input type="hidden" name="status" value="all"></form>
        <a class="round find-link" href="{{ route('tasks.index') }}" aria-label="Find a task"><x-icon name="search" /></a>
        <a class="round" data-live="bell" href="{{ route('alerts') }}" aria-label="Alerts{{ $unread ? ", $unread new" : '' }}"><x-icon name="bell" />@if ($unread)<span class="n" aria-hidden="true">{{ min($unread, 99) }}</span>@endif</a>
        <button type="button" class="btn" data-open="quick" title="Press N" aria-label="New task" aria-keyshortcuts="N"><x-icon name="plus" /><span>New task</span><kbd aria-hidden="true">N</kbd></button>
        <details class="me">
            <summary aria-label="Your menu"><x-avatar :user="$me" /></summary>
            <div class="menu">
                <p><b>{{ $me->name }}</b><small>{{ $me->roleLabel() }}</small></p>
                <x-clocks />
                @foreach ($nav as $i)@unless (in_array($i, $dock, true))<a class="small-only" href="{{ route($i[0]) }}"><x-icon :name="$i[2]" />{{ $i[1] }}</a>@endunless @endforeach
                @foreach ($more as $i)<a href="{{ route($i[0]) }}" @if (request()->routeIs($i[0])) aria-current="page" @endif><x-icon :name="$i[2]" />{{ $i[1] }}</a>@endforeach
                <div class="rule">
                    <a href="{{ route('account') }}" @if (request()->routeIs('account')) aria-current="page" @endif><x-icon name="team" />Your account</a>
                    <button type="button" data-theme-switch><x-icon name="light" /><span>{{ $light ? 'Use the dark look' : 'Use the light look' }}</span></button>
                    <button type="button" class="keys-link" data-open="keys" aria-keyshortcuts="?"><x-icon name="keys" />Keyboard shortcuts<kbd aria-hidden="true">?</kbd></button>
                    <form method="post" action="{{ route('logout') }}" data-turbo="false">@csrf<button><x-icon name="out" />Sign out</button></form>
                </div>
            </div>
        </details>
    </div>
</header>
<main id="main">
    @include('partials.flash')
    @yield('content')
</main>
<nav class="dock" data-live="dock" aria-label="Main, small screens">
    @foreach ($dock as $i)<a href="{{ route($i[0]) }}" @if (request()->routeIs($i[3])) aria-current="page" @endif><x-icon :name="$i[2]" size="21" />{{ $i[1] }}@if (! empty($i[4]))<span class="n" aria-hidden="true">{{ $i[4] }}</span>@endif</a>@endforeach
</nav>
<dialog id="keys" class="dlg" data-notes="{{ route('notes') }}" aria-labelledby="keys-h">
    <header><h2 id="keys-h">Keyboard shortcuts</h2><button type="button" class="x" data-close aria-label="Close"><x-icon name="close" /></button></header>
    {{-- Every key app.js listens for. A new one goes here too, with a <kbd> beside its button. --}}
    <dl class="keys">
        <div><dt>New task</dt><dd><kbd>N</kbd></dd></div>
        <div><dt>Clear your head</dt><dd><kbd>C</kbd></dd></div>
        <div><dt>Find a task</dt><dd><kbd>/</kbd></dd></div>
        @foreach ($nav as $i)@isset($keys[$i[0]])<div><dt>Go to {{ $i[1] }}</dt><dd><kbd>{{ $keys[$i[0]] }}</kbd></dd></div>@endisset @endforeach
        <div><dt>Show this list</dt><dd><kbd>?</kbd></dd></div>
        <div><dt>Close a window or menu</dt><dd><kbd>Esc</kbd></dd></div>
        @if ($me->allows('assign'))<div><dt>Move between the tabs in "Needs a decision"</dt><dd><kbd>←</kbd> <kbd>→</kbd></dd></div>@endif
    </dl>
    <p class="hint">Letters, / and ? work when you're not typing in a box.</p>
</dialog>
<dialog id="quick" class="dlg" aria-labelledby="quick-h" @if ($errors->quick->any()) data-autoopen @endif>
    <form method="post" action="{{ route('tasks.store') }}">
        @csrf
        <header><h2 id="quick-h">New task</h2><button type="button" class="x" data-close aria-label="Close"><x-icon name="close" /></button></header>
        @if ($quickProjects->isEmpty())
            <p class="empty">Tasks live in a project, and you're not in one yet. {{ $me->allows('manage') ? 'Create a project first.' : 'Ask your manager to add you to one.' }}</p>
            @if ($me->allows('manage'))<a class="btn" href="{{ route('projects.create') }}">New project</a>@endif
        @else
            <x-field label="What needs to be done?" name="title" bag="quick"><input name="title" required maxlength="200" value="{{ $errors->quick->any() ? old('title') : '' }}" autofocus autocomplete="off"></x-field>
            <div class="grid2">
                <x-field label="Project" name="project_id" bag="quick"><select name="project_id" required><x-options :list="$quickProjects->pluck('name', 'id')" :value="$errors->quick->any() ? old('project_id') : ($currentProject ?? null)" empty="Choose a project" /></select></x-field>
                <x-field label="Group" name="service" bag="quick" hidden><x-service-pick :projects="$quickProjects" :value="$errors->quick->any() ? old('service') : null" /></x-field>
                <x-field label="Assign to" name="assignee_id" bag="quick">
                    @if ($me->allows('assign'))
                        <select name="assignee_id"><x-options :list="$quickPeople->pluck('name', 'id')" :value="$errors->quick->any() ? old('assignee_id') : null" empty="Nobody yet" /></select>
                    @else
                        <input value="{{ $me->name }} (you)" disabled>
                    @endif
                </x-field>
                <x-field label="Priority" name="priority" bag="quick"><select name="priority"><x-options :list="config('teams.priorities')" :value="$errors->quick->any() ? old('priority') : 2" /></select></x-field>
                <x-field label="Due date" name="due_date" bag="quick"><input type="date" min="2000-01-01" max="2099-12-31" name="due_date" value="{{ $errors->quick->any() ? old('due_date') : '' }}"></x-field>
            </div>
            <x-field label="Short description" name="description" bag="quick" optional><textarea name="description" rows="3" maxlength="20000">{{ $errors->quick->any() ? old('description') : '' }}</textarea></x-field>
            <footer><button type="button" class="btn ghost" data-close>Cancel</button><button class="btn">Create task</button></footer>
        @endif
    </form>
</dialog>
</body>
</html>
