<div class="head"><div><h1>Master list</h1><p class="lead">What new projects start with. Projects that already exist keep the tasks and checklists they have.</p></div></div>
<nav class="tabs" aria-label="Master list">
    @foreach (config('teams.project_types') as $k => $l)<a href="{{ route('work-list', $k === 'recurring' ? [] : ['type' => $k]) }}" @if (($type ?? null) === $k) aria-current="page" @endif>{{ $l }} tasks</a>@endforeach
    <a href="{{ route('work-list.checklists') }}" @if (empty($type)) aria-current="page" @endif>Checklists</a>
</nav>
