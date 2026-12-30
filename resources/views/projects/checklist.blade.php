@php($canMove = $project->canMove($user))
@php($owner = $user->allows('owners'))
@php($paused = $project->status !== $project->phase)
@php($phases = config('teams.project_phases'))
@php($keys = array_keys($phases))
@php($at = $project->phaseNumber())
@php($next = $keys[$at + 1] ?? null)
@php($left = $checks->get($project->phase, collect())->whereNull('done_at')->count())
@error('phase')<div class="flash error" role="alert">{{ $message }}</div>@enderror
@if ($paused)<p class="flash">{{ $project->status === 'archived' ? 'This project is archived.' : 'This project is on hold. No new recurring tasks are created.' }}</p>@endif
@foreach ($phases as $k => $l)
@php($items = $checks->get($k, collect()))
@php($i = $loop->index)
<section @class(['panel', 'phase', 'later' => $i > $at]) id="{{ $k }}">
    <header><h2>{{ $l }}</h2><small>{{ $i < $at ? 'Finished' : ($i > $at ? 'Later' : 'Now') }}@if ($items->isNotEmpty()), {{ $items->whereNotNull('done_at')->count() }} of {{ $items->count() }} done @endif</small>
        @if ($owner)<button type="button" class="link end" data-open="checks-{{ $k }}">Edit this checklist</button>@endif</header>
    @if ($items->isEmpty())<p class="empty">Nothing in this checklist.</p>
    @else @if ($i < $at)<details><summary class="pad"><span class="link">Show what was ticked</span></summary>@endif<ul class="checks">@foreach ($items as $c)<li @class(['done' => $c->done_at])>
        @if ($i === $at)<form method="post" action="{{ route('checks.tick', [$project->id, $c->id]) }}">@csrf<input type="hidden" name="done" value="{{ $c->done_at ? 0 : 1 }}"><button class="tick" aria-pressed="{{ $c->done_at ? 'true' : 'false' }}" aria-label="{{ $c->title }}"><x-icon name="check" size="16" /></button></form>
        @else<span class="tick" aria-hidden="true">@if ($c->done_at)<x-icon name="check" size="16" />@endif</span>@endif
        <div><span>{{ $c->title }}</span>@if ($c->done_at)<small>{{ $c->doneBy?->name ?? 'Someone' }}, {{ \App\Support\Dates::stamp($c->done_at) }}</small>@elseif ($c->service && count($project->services) > 1)<small>{{ \App\Models\WorkGroup::label($c->service) }}</small>@endif</div></li>
    @endforeach</ul>@if ($i < $at)</details>@endif @endif
    @if ($i === $at && $canMove)
    <div class="pad acts">
        @if ($paused)<form method="post" action="{{ route('phase.state', $project->id) }}">@csrf<input type="hidden" name="state" value="resume"><button class="btn">{{ $project->status === 'archived' ? 'Bring back from the archive' : 'Start the project again' }}</button></form>
        @else
            @if ($next && $left && $owner)<button type="button" class="btn ghost" data-open="skip">Move to {{ $phases[$next] }} without them</button>
            @elseif ($next)<form method="post" action="{{ route('phase.move', $project->id) }}" @if ($next === 'closed' && $openTasks) data-confirm="{{ $openTasks }} {{ Str::plural('task', $openTasks) }} in this project {{ $openTasks === 1 ? 'is' : 'are' }} not finished. Close it anyway?" @endif>@csrf<input type="hidden" name="from" value="{{ $project->phase }}"><button class="btn" @disabled($left)>Move to {{ $phases[$next] }}</button></form>@endif
            @if ($next)<form method="post" action="{{ route('phase.state', $project->id) }}">@csrf<input type="hidden" name="state" value="on_hold"><button class="btn ghost">Put on hold</button></form>
            @else<form method="post" action="{{ route('phase.state', $project->id) }}">@csrf<input type="hidden" name="state" value="archived"><button class="btn ghost">Archive</button></form>@endif
            @if ($at)<form method="post" action="{{ route('phase.move', $project->id) }}" data-confirm="Move this project back to {{ $phases[$keys[$at - 1]] }}?">@csrf<input type="hidden" name="from" value="{{ $project->phase }}"><input type="hidden" name="back" value="1"><button class="link">Back to {{ $phases[$keys[$at - 1]] }}</button></form>@endif
        @endif
    </div>
    @if ($next && $left && ! $paused)<p class="more mute">{{ $left }} {{ Str::plural('item', $left) }} left before this project can move to {{ $phases[$next] }}.</p>@endif
    @endif
</section>
@if ($owner)
@php($mine = $errors->checklist->any() && old('phase') === $k)
<dialog id="checks-{{ $k }}" class="dlg wide" aria-labelledby="checks-h-{{ $k }}" @if ($mine) data-autoopen @endif><form method="post" action="{{ route('checks.edit', $project->id) }}">@csrf @method('put')<input type="hidden" name="phase" value="{{ $k }}">
    <header><h2 id="checks-h-{{ $k }}">{{ $l }} checklist</h2><button type="button" class="x" data-close aria-label="Close"><x-icon name="close" /></button></header>
    <p class="hint">Only for this project. To change it for every new project, use the <a href="{{ route('work-list.checklists') }}#{{ $k }}">master checklists</a>.</p>
    @if ($mine)<p class="err" role="alert">{{ $errors->checklist->first() }}</p>@endif
    @foreach ($items as $c)<div class="field"><input name="items[{{ $c->id }}]" maxlength="200" value="{{ $mine ? old("items.{$c->id}") : $c->title }}" aria-label="Item {{ $loop->iteration }}"></div>@endforeach
    @if ($items->isNotEmpty())<p class="hint">Empty a line to remove it.</p>@endif
    <x-field label="Add items, one on each line" name="new" optional><textarea name="new" rows="3" maxlength="5000">{{ $mine ? old('new') : '' }}</textarea></x-field>
    <footer><button type="button" class="btn ghost" data-close>Cancel</button><button class="btn">Save</button></footer></form></dialog>
@endif
@endforeach
@if ($owner && $next && $left && ! $paused)
<dialog id="skip" class="dlg" aria-labelledby="skip-h"><form method="post" action="{{ route('phase.move', $project->id) }}">@csrf<input type="hidden" name="from" value="{{ $project->phase }}">
    <header><h2 id="skip-h">Move to {{ $phases[$next] }} with {{ $left }} left?</h2><button type="button" class="x" data-close aria-label="Close"><x-icon name="close" /></button></header>
    <x-field label="Why?" name="reason" hint="Everyone in the project sees this under Activity."><input name="reason" required maxlength="400"></x-field>
    <footer><button type="button" class="btn ghost" data-close>Cancel</button><button class="btn">Move to {{ $phases[$next] }}</button></footer></form></dialog>
@endif
