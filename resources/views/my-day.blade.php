@extends('layouts.app')
@section('title', 'My day')
@section('content')
@php($now = \App\Support\Dates::now())
@php($n = $day->focus->count())
<div class="bento" data-live="page">
    <div class="stack w5">
        <section class="panel lit">
            <div class="row">
                <h1><span class="sr">My day, </span>{{ $now->format('M j') }}</h1>
                <div class="ring-b"><x-ring :value="$planned ? $done->count() / $planned * 100 : 0" size="84" :text="$done->count().'/'.$planned" :label="$done->count().' of '.$planned.' done this week'" /><small aria-hidden="true">done this week</small></div>
            </div>
            <x-clocks />
            <p class="say">Good {{ $now->hour < 12 ? 'morning' : ($now->hour < 17 ? 'afternoon' : 'evening') }}, {{ Str::before($me->name, ' ') }}. {{ $day->must ? $day->must.' '.Str::plural('task', $day->must).' to focus on'.($day->overdue ? ', '.$day->overdue.' overdue' : '').'.' : ($n ? 'Nothing is urgent, so pick up what is next.' : 'Nothing is due or in progress.') }}</p>
            <ol class="week" aria-label="This week">
                @foreach ($week as [$date, $due])
                    <li @class(['today' => $date->isSameDay($now), 'past' => $date->lt($now->copy()->startOfDay())]) title="{{ $date->format('l j F') }}: {{ $due }} due"><small>{{ $date->format('D') }}</small><b>{{ $date->format('j') }}</b><span class="dots" role="img" aria-label="{{ $due }} due">@for ($i = 0; $i < min($due, 5); $i++)<i></i>@endfor</span></li>
                @endforeach
            </ol>
        </section>
        <section class="panel jot" data-keep>
            <header><h2>Clear your head</h2><kbd title="Press C" aria-hidden="true">C</kbd><small>One line for each task</small><button type="button" class="link end" data-open="how">How to write this</button></header>
            <form method="post" action="{{ route('notes.read') }}" data-turbo="false" class="pad">@csrf
                <textarea name="text" rows="3" required maxlength="12000" aria-label="Your list" placeholder="Fix the contact form tomorrow&#10;Send Green Cafe the draft by Friday, urgent"></textarea>
                <footer><small>We find the dates, projects and urgency. You check before anything is created.</small><button class="btn ghost sm">Find the tasks</button></footer>
            </form>
        </section>
        <section class="panel grow">
            <header><h2>Your next 7 days</h2><span class="end mute">{{ $load['hours'] + 0 }} of {{ $load['capacity'] + 0 }} hours booked</span></header>
            <div class="pad"><x-meter :value="$load['percent']" :level="$load['level'] === 'good' ? null : $load['level']" :of="20" :label="$load['percent'].'% booked'" />
            @if ($load['guessed'])<p class="hint">{{ $load['guessed'] }} {{ Str::plural('task', $load['guessed']) }} without an estimate counted as {{ config('teams.workload.no_estimate_hours') }} hours.</p>@endif</div>
        </section>
    </div>
    <x-notes-help />
    <div class="stack w7">
        <section class="panel grow first">
            <header><h2>Do this next</h2><small>We suggest the order. Move things if you know better.</small></header>
            @if (! $n)
                <p class="empty">You're clear for today. {{ $day->upcoming->isNotEmpty() ? 'Start on something from the week below.' : 'New work will show up here when it is assigned to you.' }}</p>
            @else
                <ol class="focus">@foreach ($day->focus as $t)
                    @php($finish = $t->reviewer_id && $t->reviewer_id !== $me->id ? 'under_review' : 'completed')
                    <li>
                        <form method="post" action="{{ route('tasks.move', $t->id) }}">@csrf<input type="hidden" name="status" value="{{ $finish }}"><button class="tick" aria-label="{{ $finish === 'completed' ? 'Mark done' : 'Send for review' }}: {{ $t->title }}" title="{{ $finish === 'completed' ? 'Mark done' : 'Send for review' }}"><x-icon name="check" size="15" /></button></form>
                        <div><a class="t" href="{{ route('tasks.show', $t->id) }}">{{ $t->title }}</a>@if ($t->assigned_at?->gt(now()->subDays(2)) && $t->created_by !== $me->id)<span class="tag plain new">New</span>@endif<small><span class="why">{{ $t->smart['why'] }}</span>{{ $t->smart['why'] ? ' · ' : '' }}{{ $t->project->name }}@if ($t->status === 'changes_requested') · <b class="hot">Changes requested</b>@endif</small></div>
                        <div class="side-r"><x-priority :level="$t->priority" /><x-due :task="$t" />
                            @if ($n > 1)<form method="post" action="{{ route('my-day.order') }}" class="sort">@csrf<input type="hidden" name="id" value="{{ $t->id }}"><button name="to" value="up" @disabled($loop->first) aria-label="Move up: {{ $t->title }}"><x-icon name="up" size="15" /></button><button name="to" value="down" @disabled($loop->last) aria-label="Move down: {{ $t->title }}"><x-icon name="down" size="15" /></button></form>@endif</div>
                    </li>
                @endforeach</ol>
            @endif
        </section>
        @if ($reviews->isNotEmpty())
            <section class="panel slim"><header><h2>Waiting for your review</h2></header><ul class="tlist">@foreach ($reviews as $t)<x-task-row :task="$t" />@endforeach</ul></section>
        @endif
        @if ($day->recent->isNotEmpty())
            <section class="panel slim"><header><h2>Just assigned to you</h2></header><ul class="tlist">@foreach ($day->recent as $t)<x-task-row :task="$t" :assignee="false" />@endforeach</ul></section>
        @endif
    </div>
    <section class="panel w12">
        <header><h2>The week ahead</h2><small>Drag your own tasks to another day.</small></header>
        <x-lanes :tasks="$ahead" :filters="['assignee' => 'me']" />
    </section>
    @php($lists = array_values(array_filter([['Waiting for others', $day->waiting], ['Later or no date', $day->later], ['Backlog', $day->backlog], ['Finished this week', $done]], fn ($l) => $l[1]->isNotEmpty())))
    @foreach ($lists as [$title, $list])
        <section class="panel slim {{ $loop->last && $loop->odd ? 'w12' : 'w6' }}"><header><h2>{{ $title }}</h2><span class="count">{{ $list->count() }}</span></header>
            <ul class="tlist">@foreach ($list as $t)
                @php($dep = $t->relationLoaded('dependencies') ? $t->dependencies->firstWhere('status', '<>', 'completed') : null)
                <x-task-row :task="$t" :assignee="false" :why="$t->status === 'blocked' ? config('teams.blocked_reasons.'.$t->blocked_reason) : ($title === 'Waiting for others' ? ($dep ? 'Waiting for '.$dep->ref() : config('teams.task_statuses.'.$t->status)) : null)" />
            @endforeach</ul></section>
    @endforeach
</div>
@endsection
