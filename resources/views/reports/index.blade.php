@extends('layouts.app')
@section('title', 'Reports')
@section('content')
@php($n = $r['numbers'])
@php($q = request()->query())
<div class="head"><div><h1>{{ $r['label'] }}</h1><p class="lead">{{ $all ? 'What the team did' : 'What you did' }}, counted from the work itself.</p></div>
    <div class="acts">@if ($all)<a class="btn ghost" href="{{ route('reports.client', array_filter(['client' => $f['client'] ?? null, 'project' => $f['project'] ?? null, 'period' => $f['period']])) }}">Report for a client</a>@endif<a class="btn ghost" href="{{ route('reports.excel', $q) }}">Download Excel</a><a class="btn" href="{{ route('reports.pdf', $q) }}">Download PDF</a></div></div>
@include('reports.filters', ['action' => route('reports')])
<div class="bento">
    <section class="panel lit w5">
        <div class="row"><div><p class="fig giant">{{ $n['done'] }}</p><p class="say">{{ $n['done'] === 1 ? 'task' : 'tasks' }} finished</p></div>
            @if ($n['on_time'] !== null)<div class="ring-b"><x-ring :value="$n['on_time']" size="84" :text="$n['on_time'].'%'" :label="$n['on_time'].'% on time'" /><small aria-hidden="true">on time</small></div>@endif</div>
        <p class="foot">{{ $n['done_before'] }} in the period before{{ $n['on_time_before'] !== null ? ", {$n['on_time_before']}% on time" : '' }}.</p>
    </section>
    <section class="panel w7">
        <header><h2>When it was finished</h2></header>
        <div class="pad">@if ($r['trend'])<x-bars :rows="$r['trend']" :now="-1" class="even" label="Tasks finished" />@else<p class="mute">Choose more than one day to see a pattern.</p>@endif</div>
    </section>
    <section class="panel w4"><header><h2>Went well</h2></header><ul class="says">@foreach ($r['words']['well'] as $w)<li>{{ $w }}</li>@endforeach</ul></section>
    <section class="panel w4"><header><h2>Needs attention</h2></header><ul class="says">@foreach ($r['words']['worry'] as $w)<li>{{ $w }}</li>@endforeach</ul></section>
    <section class="panel w4"><header><h2>Also</h2></header>
        <dl class="pairs"><div><dt>Tasks added</dt><dd>{{ $n['created'] }}</dd></div><div><dt>Hours logged</dt><dd>{{ $n['hours'] + 0 }}</dd></div><div><dt>Requests received</dt><dd>{{ $n['requests_new'] }}</dd></div><div><dt>Requests resolved</dt><dd>{{ $n['requests_solved'] }}</dd></div>@if ($n['approvals_answered'])<div><dt>Clients answer approvals in</dt><dd>{{ \App\Support\Report::time($n['approval_hours']) }}</dd></div>@endif</dl></section>
    @foreach (array_filter([['By project', $r['projects']], ['By person', $r['people']], ['By kind of work', $r['categories']]], fn ($g) => $g[1]) as [$title, $rows])
        <section class="panel {{ $r['people'] ? 'w4' : 'w6' }}"><header><h2>{{ $title }}</h2><small>finished, on time</small></header>
            @php($top = max(array_column($rows, 'done')))
            <ul>@foreach (array_slice($rows, 0, 10) as $x)<li class="share"><span>{{ $x['name'] }}</span><progress max="{{ $top }}" value="{{ $x['done'] }}" aria-label="{{ $x['done'] }} finished"></progress><b class="fig">{{ $x['done'] }}</b><small>{{ $x['on_time'] === null ? '–' : $x['on_time'].'%' }}</small></li>@endforeach</ul></section>
    @endforeach
    @foreach ([['Finished', $r['done'], 'w12'], ['Overdue now', $r['overdue'], 'w6'], ['Due in the next 7 days', $r['next'], 'w6'], ['Blocked now', $r['blocked'], 'w12']] as [$title, $rows, $w])
        @if ($rows)<section class="panel {{ $w }}"><header><h2>{{ $title }}</h2><span class="count">{{ $title === 'Finished' ? $n['done'] : count($rows) }}</span></header>
            <div class="scroll" tabindex="0" role="region" aria-label="Tasks in this report"><table class="table"><thead><tr><th>Task</th><th>Project</th>@if ($all)<th>Person</th>@endif<th>{{ $title === 'Finished' ? 'Done' : 'Due' }}</th></tr></thead><tbody>
            @foreach ($rows as $t)<tr><td><a href="{{ route('tasks.show', $t['id']) }}">{{ $t['title'] }}</a>@if ($t['why']) <small>{{ $t['why'] }}</small>@endif</td><td>{{ $t['project'] }}</td>@if ($all)<td>{{ $t['person'] ?? 'Nobody' }}</td>@endif<td @class(['hot' => $t['late']])>{{ ($d = $t['done'] ?? $t['due']) ? date('j M', strtotime($d)) : 'No date' }}{{ $t['done'] && $t['late'] ? ', late' : '' }}</td></tr>@endforeach
            </tbody></table></div>@if ($title === 'Finished' && $n['done'] > count($rows))<p class="more mute">Showing the latest {{ count($rows) }}.</p>@endif</section>@endif
    @endforeach
</div>
@endsection
