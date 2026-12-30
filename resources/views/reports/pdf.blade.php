{{-- One page to act on, then the projects and people behind it, then the full lists. --}}
@php($n = $r['numbers'])
@php($day = fn ($d, $f = 'j M') => $d ? date($f, strtotime($d)) : '–')
@php($show = fn ($v, $kind) => $v === null ? '–' : ($kind === 'time' ? \App\Support\Report::time($v) : ($v + 0).($kind === 'percent' ? '%' : '')))
<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Team report, {{ $r['label'] }}</title>@include('reports.pdf-style')</head><body>
<table class="top"><tr><td><img src="{{ public_path('brand/meriity-logo.svg') }}" alt="Meriity"></td><td class="kind">Internal report<br>{{ \App\Support\Dates::now()->format('j F Y, g:i a') }}, by {{ $by }}</td></tr></table>
<h1>Team performance report</h1><p class="sub">{{ $r['label'] }}. {{ $for }}.</p>
<p class="key">{{ $r['headline'] }}</p>

<h2>Scorecard</h2>
<table class="list"><thead><tr><th>Measure</th><th class="r">This period</th><th class="r">Period before</th><th class="r">Change</th></tr></thead><tbody>
@foreach (\App\Support\Report::scorecard($r) as $x)<tr><td>{{ $x['name'] }}</td><td class="r big">{{ $show($x['now'], $x['kind']) }}</td><td class="r mute">{{ $show($x['before'], $x['kind']) }}</td><td class="r {{ $x['tone'] }}">{{ $x['change'] }}</td></tr>@endforeach
</tbody></table>
<p class="mute"><small>Period before: {{ $r['label_before'] }}. Right now: {{ $n['open'] }} open {{ Str::plural('task', $n['open']) }}, {{ $n['overdue'] }} overdue, {{ $n['blocked'] }} blocked, {{ $n['approvals_waiting'] }} waiting for a client to approve.</small></p>

@php($max = 5)
<h2>Decisions and actions needed <small>{{ count($r['actions']) > $max ? 'the '.$max.' most pressing of '.count($r['actions']) : '' }}</small></h2>
@if ($r['actions'])<table class="list"><thead><tr><th>What</th><th style="width: 30%">Why</th><th style="width: 20%">Who</th></tr></thead><tbody>
@foreach (array_slice($r['actions'], 0, $max) as $x)<tr><td><b>{{ $x['title'] }}</b><br><small>{{ $x['project'] }}</small></td><td @class(['late' => $x['rank'] === 0])>{{ $x['why'] }}</td><td @class(['late' => ! $x['who']])>{{ $x['who'] ?? 'Needs someone' }}</td></tr>@endforeach
</tbody></table>@else<p>Nothing is overdue, blocked, waiting for a client or without a person.</p>@endif

<h2 class="break">Project status</h2>
@if ($r['health'])@php($count = array_count_values(array_column($r['health'], 'level')))
<p class="mute">{{ collect(['risk' => 'at risk', 'watch' => 'needing attention', 'good' => 'on track', 'idle' => 'on hold'])->filter(fn ($l, $k) => isset($count[$k]))->map(fn ($l, $k) => $count[$k].' '.$l)->implode(', ') }}.</p>
<table class="list"><thead><tr><th>Project</th><th>Status</th><th style="width: 92px">Progress</th><th class="r">Finished</th><th class="r">Overdue</th><th class="r">Blocked</th><th class="r">Due</th></tr></thead><tbody>
@foreach ($r['health'] as $p)<tr><td><b>{{ $p['name'] }}</b><br><small>{{ implode('. ', array_filter([$p['client'] === $p['name'] ? null : ($p['client'] ?? 'Internal'), $p['manager'] ? 'Led by '.$p['manager'] : null])) }}</small></td><td><span class="st {{ $p['level'] }}">{{ $p['label'] }}{{ $p['score'] !== null ? ', '.$p['score'] : '' }}</span>@if ($p['why'] && $p['level'] !== 'good')<br><small>{{ $p['why'] }}</small>@endif</td>
<td>{{ $p['progress'] }}%<div class="track"><div class="fill" style="width: {{ $p['progress'] }}%"></div></div></td><td class="r">{{ $p['finished'] }}</td><td @class(['r', 'late' => $p['overdue']])>{{ $p['overdue'] }}</td><td class="r">{{ $p['blocked'] }}</td><td class="r">{{ $day($p['due'], 'j M Y') }}</td></tr>@endforeach
</tbody></table>
@else<p class="mute">Project status covers whole projects, so it is left out of a report on one person, one kind of work or one priority.</p>@endif

@if ($r['trend'] && $n['done'])<h2>Tasks finished over the period</h2><img class="chart" src="{{ \App\Support\Pdf::columns($r['trend']) }}" alt="">@endif

@foreach (array_filter([['By project', $r['health'] ? [] : $r['projects']], ['By person', $r['people']], ['By kind of work', array_column($r['categories'], 'name') === ['No category'] ? [] : $r['categories']]], fn ($g) => $g[1]) as [$t, $rows])@php($top = max(array_column($rows, 'done')))
<h2>{{ $t }}</h2><table class="list"><thead><tr><th style="width: 34%">{{ ['By project' => 'Project', 'By person' => 'Person', 'By kind of work' => 'Kind of work'][$t] }}</th><th>Finished</th><th class="r"></th><th class="r">Share</th><th class="r">On time</th>@if ($n['hours'])<th class="r">Hours</th>@endif</tr></thead><tbody>
@foreach (array_slice($rows, 0, 20) as $x)<tr><td>{{ $x['name'] }}</td><td style="width: 26%; padding-top: 8px"><div class="fill" style="width: {{ max(2, round($x['done'] / $top * 100)) }}%"></div></td><td class="r"><b>{{ $x['done'] }}</b></td><td class="r">{{ round($x['done'] / $n['done'] * 100) }}%</td><td class="r">{{ $x['on_time'] === null ? '–' : $x['on_time'].'%' }}</td>@if ($n['hours'])<td class="r">{{ $x['hours'] + 0 }}</td>@endif</tr>@endforeach
</tbody></table>
@endforeach

@php($open = collect($r['open']))
@foreach ([['Finished', $r['done'], 'done'], ['Overdue now', $open->where('late', true)->all(), 'due'], ['Blocked now', $open->where('status', 'blocked')->all(), 'due'], ['Due in the next 7 days', $r['next'], 'due']] as [$t, $rows, $date])@if ($rows)
<h2 @class(['break' => $loop->first])>{{ $t }} <small>{{ count($rows) > 150 ? 'the first 150 of '.count($rows).', all of them are in the Excel version' : count($rows) }}</small></h2>
<table class="list"><thead><tr><th class="ref">Task</th><th></th><th style="width: 24%">Project</th><th style="width: 18%">Person</th><th class="r" style="width: 12%">{{ $date === 'done' ? 'Finished' : 'Due' }}</th></tr></thead><tbody>
@foreach (array_slice($rows, 0, 150) as $x)<tr><td class="mute ref">{{ $x['ref'] }}</td><td>{{ $x['title'] }}@if ($x['why'])<br><small>{{ $x['why'] }}</small>@endif</td><td>{{ $x['project'] }}</td><td>{{ $x['person'] ?? 'Nobody' }}</td><td @class(['r', 'late' => $x['late']])>{{ $day($x[$date]) }}{{ $date === 'done' && $x['late'] ? ', late' : '' }}</td></tr>@endforeach
</tbody></table>@endif @endforeach

<h2>How this is counted</h2><table class="defs">@foreach (\App\Support\Report::notes($r) as $k => $v)<tr><td>{{ $k }}</td><td>{{ $v }}</td></tr>@endforeach</table>
</body></html>
