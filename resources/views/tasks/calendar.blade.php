{{-- One month of due dates. The days work like "The week ahead": a task you may edit can be dragged to another day. --}}
@php($me = auth()->user())
@php($now = \App\Support\Dates::now())
@php($today = $now->toDateString())
@php($to = fn (string $m) => route('tasks.index', ['view' => 'calendar', 'month' => $m] + $keep))
<section class="panel" data-live="page">
    <header class="month-top"><h2>{{ $month->format('F Y') }}</h2>
        <nav class="acts" aria-label="Month"><a class="btn ghost sm" href="{{ $to($month->copy()->subMonth()->format('Y-m')) }}" rel="prev" aria-label="Previous month">Previous</a><a class="btn ghost sm" href="{{ $to($now->format('Y-m')) }}">Today</a><a class="btn ghost sm" href="{{ $to($month->copy()->addMonth()->format('Y-m')) }}" rel="next" aria-label="Next month">Next</a></nav></header>
    <div class="month-days" aria-hidden="true">@foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d)<span>{{ $d }}</span>@endforeach</div>
    <ol class="month" data-lanes>
        @for ($d = $from->copy(); $d->lte($until); $d->addDay())
            @php($day = $d->toDateString())
            @php($on = $days->get($day, collect()))
            <li @class(['lane', 'today' => $day === $today, 'out' => $d->month !== $month->month, 'free' => $on->isEmpty(), 'asked' => $day === request('day')]) id="day-{{ $day }}" data-day="{{ $day }}" aria-label="{{ $d->format('l j F') }}{{ $on->isEmpty() ? '' : ', '.$on->count().' '.Str::plural('task', $on->count()) }}">
                <header><small>{{ $day === $today ? 'Today' : $d->format('D') }}</small> <b>{{ $d->format('j') }}</b></header>
                <ul>@foreach ($on->take(4) as $t)@include('tasks.calendar-task')@endforeach</ul>
                @if ($on->count() > 4)<details><summary>{{ $on->count() - 4 }} more</summary><ul>@foreach ($on->slice(4) as $t)@include('tasks.calendar-task')@endforeach</ul></details>@endif
            </li>
        @endfor
    </ol>
    @if ($days->isEmpty())<p class="empty">No tasks are due in this month with these filters.</p>@endif
    <p class="more mute">@if ($days->flatten()->contains(fn ($t) => $t->canManage($me)))<span class="drag-hint">Drag a task to another day to change its due date.</span> @endif @if ($undated) {{ $undated }} {{ Str::plural('task', $undated) }} without a due date {{ $undated === 1 ? 'is' : 'are' }} not shown. <a href="{{ route('tasks.index', ['due' => 'none'] + $keep) }}">See {{ $undated === 1 ? 'it' : 'them' }}</a>@endif</p>
</section>
