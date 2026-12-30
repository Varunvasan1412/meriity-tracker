{{-- The answer to "where are we, what are you doing, when will it be finished?", with a message ready to send. --}}
<section class="panel lit standing" aria-labelledby="standing">
    <header><h2 id="standing">Where things stand</h2><button type="button" class="btn sm" data-copy-from="standing-text">Copy as a message</button></header>
    @foreach ($rows as $r)@php($p = $r['project'])
        <div class="stand">
            <h3><a href="{{ route('projects.show', $p->id) }}">{{ $p->name }}</a></h3>
            <div><small>Done so far</small>
                @if ($r['total'])<b>{{ $r['done'] }} of {{ $r['total'] }}</b><progress max="{{ $r['total'] }}" value="{{ $r['done'] }}" aria-label="Done so far"></progress>
                @else<p>No work here is shown to the client yet.</p>@endif</div>
            <div><small>Working on now</small>
                @if ($r['now']->isNotEmpty())<ul>@foreach ($r['now']->take(4) as $t)<li><a href="{{ route('tasks.show', $t->id) }}">{{ $t->title }}</a><small>{{ $t->assignee?->name ?? 'Nobody yet' }}{{ $t->status === 'blocked' ? ', blocked' : '' }}{{ $t->due_date ? ', '.($t->isOverdue() ? '' : 'due ').str_replace(['Today', 'Tomorrow'], ['today', 'tomorrow'], \App\Support\Dates::due($t->due_date)) : '' }}</small></li>@endforeach</ul>
                    @if ($r['now']->count() > 4)<small>and {{ $r['now']->count() - 4 }} more</small>@endif
                @elseif ($r['finish'] === 'finished')<p>Everything is finished.</p>
                @elseif ($r['next']->isNotEmpty())<p>Nothing right now. Next is <a href="{{ route('tasks.show', $r['next'][0]->id) }}">{{ $r['next'][0]->title }}</a>.</p>
                @else<p>Nothing right now.</p>@endif
                @if ($r['internal'])<small>{{ $r['internal'] }} internal {{ Str::plural('task', $r['internal']) }} in progress, not in the message</small>@endif</div>
            <div><small>Finish date</small>
                @switch($r['finish'])
                    @case('finished')<b>Finished</b>@break
                    @case('on_hold')<b>On hold</b>@break
                    @case('none')<b>Not set</b><small>@if (auth()->user()->allows('manage'))<a href="{{ route('projects.edit', $p->id) }}">Set a date</a> so the message can give one.@else The message says so.@endif</small>@break
                    @case('unsure')<b>{{ $p->due_date->format('j M Y') }}, not certain</b><small>{{ $r['why'] }}. The message says you're checking the date.</small>@break
                    @default<b>{{ $p->due_date->format('j M Y') }}</b><small>{{ $r['level'] === 'good' ? 'On track' : $r['why'] }}</small>
                @endswitch</div>
        </div>
    @endforeach
    <details><summary>Read or change the message first</summary><textarea id="standing-text" rows="{{ min(18, substr_count($message, "\n") + 2) }}" aria-label="Message for {{ $client->name }}">{{ $message }}</textarea></details>
    <p class="foot">The message and the counts use only work the client can see.{{ $only ? " They cover $only, the ones you can open." : '' }}{{ $planning ? ' Projects still in onboarding are left out.' : '' }}</p>
</section>
