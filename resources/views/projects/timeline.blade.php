<section class="panel">
    <header><h2>Timeline</h2><small>From the start date, or the day it was created, to the due date.</small></header>
    @if (! $rows['bars'])<p class="empty">Give tasks a due date and they'll show here.</p>@else
    <div class="scroll"><ol class="tline">
        <li class="axis" aria-hidden="true"><span></span><svg height="22" width="100%">@foreach ($rows['weeks'] as [$x, $l])<text x="{{ $x / 10 }}%" y="14">{{ $l }}</text>@endforeach</svg><span></span></li>
        @foreach ($rows['bars'] as $b)@php($t = $b['task'])
        <li><a href="{{ route('tasks.show', $t->id) }}">{{ $t->title }}</a>
            <svg height="26" width="100%" role="img" aria-label="{{ config("teams.task_statuses.{$t->status}") }}, due {{ $t->due_date->format('j M') }}">@foreach ($rows['weeks'] as [$x])<line class="gl" x1="{{ $x / 10 }}%" x2="{{ $x / 10 }}%" y1="0" y2="26"/>@endforeach<line class="now" x1="{{ $rows['today'] / 10 }}%" x2="{{ $rows['today'] / 10 }}%" y1="0" y2="26"/><rect @class(['done' => $t->status === 'completed', 'late' => $t->isOverdue(), 'stuck' => $t->status === 'blocked']) x="{{ $b['x'] / 10 }}%" width="{{ $b['w'] / 10 }}%" y="6" height="14" rx="5"/></svg>
            <span class="due-w"><x-due :task="$t" /></span></li>
        @endforeach
    </ol></div>
    <p class="more mute">Blue is open, green is done, red is late, amber is blocked. The dashed line is today.@if ($undated) {{ $undated }} open {{ Str::plural('task', $undated) }} without a due date {{ $undated === 1 ? 'is' : 'are' }} not shown.@endif</p>
    @endif
</section>
