@php($n = $r['numbers'])
<div class="bento">
    <section class="panel lit w5">
        <div><p class="fig giant">{{ $n['done'] }}</p><p class="say">{{ $n['done'] === 1 ? 'piece' : 'pieces' }} of work finished</p></div>
        <p class="foot">{{ $r['label'] }}{{ $r['project'] ? ", {$r['project']}" : '' }}</p>
    </section>
    <section class="panel w7">
        @if (! empty($r['note']))<header><h2>From Meriity</h2></header><div class="prose pad">@text($r['note'])</div>
        @else<header><h2>When it was finished</h2></header><div class="pad">@if ($r['trend'])<x-bars :rows="$r['trend']" :now="-1" class="even" label="Work finished" />@else<p class="mute">One day only.</p>@endif</div>@endif
    </section>
    @foreach ([['Finished', $r['done'], 'done'], ['In progress', $r['going'], 'due'], ['Next', $r['next'], 'due'], ['Your requests, resolved', $r['solved'], 'done'], ['Waiting for your answer', $r['waiting'], 'since']] as [$title, $rows, $date])
        @if ($rows)<section class="panel w6"><header><h2>{{ $title }}</h2><span class="count">{{ count($rows) }}</span></header>
            <ul class="plain">@foreach ($rows as $t)<li><span>{{ $t['title'] }}</span><small>{{ $t[$date] ? ($date === 'due' ? 'due ' : ($date === 'since' ? 'since ' : '')).date('j M', strtotime($t[$date])) : '' }}</small></li>@endforeach</ul></section>@endif
    @endforeach
    @if (! $r['done'] && ! $r['going'] && ! $r['next'])<section class="panel w12"><p class="empty">There's no client-visible work in this period. Mark tasks as client-visible to include them.</p></section>@endif
</div>
