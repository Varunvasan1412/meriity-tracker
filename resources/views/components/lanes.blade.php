{{-- The next 7 days. A task you may edit can be dragged to another day. The arrow opens the calendar at that day, with the same filters. --}}
@props(['tasks', 'people' => false, 'filters' => []])
@php($me = auth()->user())
<ol class="lanes" data-lanes>
    @for ($i = 0; $i < 7; $i++)
        @php($d = \App\Support\Dates::now()->addDays($i))
        @php($on = $tasks->filter(fn ($t) => $t->due_date?->format('Y-m-d') === $d->toDateString()))
        <li @class(['lane', 'today' => $i === 0]) data-day="{{ $d->toDateString() }}" aria-label="{{ $d->format('l j F') }}">
            <header><small>{{ $i === 0 ? 'Today' : $d->format('D') }}</small> <b>{{ $d->format('j') }}</b><a href="{{ route('tasks.index', ['view' => 'calendar', 'month' => $d->format('Y-m'), 'day' => $d->toDateString()] + $filters) }}#day-{{ $d->toDateString() }}" aria-label="See {{ $d->format('l j F') }} in the calendar" title="See in the calendar" draggable="false"><x-icon name="go" size="16" /></a></header>
            <ul>@foreach ($on->take(8) as $t)<li data-id="{{ $t->id }}" data-url="{{ route('tasks.due', $t->id) }}" @if ($t->canManage($me)) draggable="true" @endif><a @class(['chip', 'p0' => $t->priority === 0]) href="{{ route('tasks.show', $t->id) }}" draggable="false" title="{{ $t->project->name }}{{ $people ? ', '.($t->assignee?->name ?? 'unassigned') : '' }}">{{ Str::limit($t->title, 60) }}</a></li>@endforeach</ul>
            @if ($on->count() > 8)<small>{{ $on->count() - 8 }} more</small>@endif
        </li>
    @endfor
</ol>
