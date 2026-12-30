{{-- What a client reads first: the result, then what we need from them, then the work. Reports shared before this
     version have no 'projects' or 'done_before', so both are optional. --}}
@php($n = $r['numbers'])
@php($day = fn ($d) => $d ? date('j M', strtotime($d)) : '')
@php($s = fn ($c, $one, $many) => $c.' '.($c === 1 ? $one : $many))
@php($one = count(array_unique(array_filter(array_column([...$r['done'], ...$r['going'], ...$r['next']], 'project')))) < 2)
@php($diff = ! empty($n['done_before']) ? $n['done'] - $n['done_before'] : null)
<!doctype html><html lang="en"><head><meta charset="utf-8"><title>{{ $r['client'] }}, {{ $r['label'] }}</title>@include('reports.pdf-style')</head><body>
<table class="top"><tr><td><img src="{{ public_path('brand/meriity-logo.svg') }}" alt="Meriity"></td><td class="kind">Prepared for {{ $r['client'] }}</td></tr></table>
<h1>Progress report</h1><p class="sub">{{ $r['client'] }}{{ $r['project'] ? ', '.$r['project'] : '' }}. {{ $r['label'] }}.</p>
<p class="key">{{ $n['done'] ? $s($n['done'], 'piece', 'pieces').' of work finished' : 'No work was finished in this period' }}{{ $n['going'] ? ' and '.$n['going'].' in progress' : '' }}.{{ $n['waiting'] ? ' '.$s($n['waiting'], 'thing needs', 'things need').' your answer.' : '' }}</p>
@if (! empty($r['note']))<div class="note">{!! nl2br(e($r['note'])) !!}</div>@endif

@if ($r['waiting'])<div class="ask"><h2>What we need from you</h2><table class="list"><tbody>@foreach ($r['waiting'] as $x)<tr><td><b>{{ $x['title'] }}</b></td><td class="r">Your approval, asked on {{ $day($x['since']) }}</td></tr>@endforeach</tbody></table></div>@endif

<h2>At a glance</h2>
<table class="tiles"><tr><td><b>{{ $n['done'] }}</b><span>finished{{ $diff === null ? '' : ($diff === 0 ? ', the same as the period before' : ', '.abs($diff).($diff > 0 ? ' more' : ' fewer').' than the period before') }}</span></td><td><b>{{ $n['going'] }}</b><span>in progress</span></td><td><b>{{ $n['solved'] }}</b><span>of your requests resolved</span></td><td><b>{{ $n['requests_open'] ?? '–' }}</b><span>of your requests still open</span></td></tr></table>

@if (! empty($r['projects']))
<h2>Progress by project</h2>
<table class="list"><thead><tr><th style="width: 40%">Project</th><th>Work finished so far</th><th class="r"></th></tr></thead><tbody>@foreach ($r['projects'] as $p)@php($pc = (int) round($p['done'] / max(1, $p['tasks']) * 100))<tr><td><b>{{ $p['name'] }}</b></td><td style="padding-top: 8px"><div class="track"><div class="fill" style="width: {{ $pc }}%"></div></div></td><td class="r">{{ $p['done'] }} of {{ $p['tasks'] }}</td></tr>@endforeach</tbody></table>
@endif
{{-- Under ten, the list below with its dates says more than a chart of ones. --}}
@if ($r['trend'] && $n['done'] >= 10)<h2>When it was finished</h2><img class="chart" src="{{ \App\Support\Pdf::columns($r['trend']) }}" alt="">@endif

@foreach ([['Finished', $r['done'], 'done', 'Finished'], ['In progress', $r['going'], 'due', 'Expected'], ['Coming next', $r['next'], 'due', 'Expected'], ['Your requests, resolved', $r['solved'], 'done', 'Resolved']] as [$t, $rows, $date, $head])@if ($rows)
<h2>{{ $t }}</h2><table class="list"><thead><tr><th>{{ $date === 'done' && $t !== 'Finished' ? 'Request' : 'Work' }}</th>@unless ($one)<th style="width: 30%">{{ isset($rows[0]['project']) ? 'Project' : '' }}</th>@endunless<th class="r" style="width: 16%">{{ $head }}</th></tr></thead><tbody>@foreach ($rows as $x)<tr><td>{{ $x['title'] }}</td>@unless ($one)<td>{{ $x['project'] ?? '' }}</td>@endunless<td class="r">{{ $day($x[$date]) }}</td></tr>@endforeach</tbody></table>
@if ($t === 'Finished' && $n['done'] > count($rows))<p class="mute">The latest {{ count($rows) }} of {{ $n['done'] }}.</p>@endif @endif @endforeach
<p class="note mute"><small>Finished counts work completed from {{ $r['label'] }}. Dates under Expected can still change. Questions about this report? Reply to your contact at Meriity.</small></p>
</body></html>
