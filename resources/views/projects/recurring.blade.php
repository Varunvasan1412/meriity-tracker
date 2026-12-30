@php($can = $user->allows('assign'))
@php($usual = collect($project->services)->flatMap(fn ($s) => config("teams.services.$s.recurring", []))->pluck(0))
@php($failed = $errors->recurring->any())
<section class="panel">
    <header><h2>Recurring work</h2><small>Each one creates a task on its day.</small></header>
    @if ($rules->isEmpty())
        <p class="empty">Nothing repeats in this project yet.@if ($can && $usual->isNotEmpty()) The usual work here is: {{ $usual->implode(', ') }}.@endif</p>
    @else<ul>@foreach ($rules as $r)
        <li class="rrow"><div class="trow-main"><b>{{ $r->title }}</b><small>{{ config("teams.frequencies.{$r->frequency}.label") }}, {{ $r->due_days ? 'due '.$r->due_days.' '.Str::plural('day', $r->due_days).' later' : 'due the same day' }}@if (count($project->services) > 1) · {{ $project->serviceLabels()[$r->service] ?? '' }}@endif</small></div>
            <div>@if ($r->is_active)<b>{{ $r->next_on->format('D j M') }}</b><small>next task</small>@else<span class="tag">Paused</span>@endif</div>
            <x-avatar :user="$r->assignee" name />
            @if ($can)<div class="acts"><button type="button" class="link" data-open="rule-{{ $r->id }}">Edit</button><form method="post" action="{{ route('recurring.toggle', [$project->id, $r->id]) }}">@csrf<button class="link">{{ $r->is_active ? 'Pause' : 'Start again' }}</button></form></div>@endif</li>
    @endforeach</ul>@endif
    @if ($can)<div class="pad acts"><button type="button" class="btn" data-open="rule-new">Add recurring work</button>
        @if ($usual->isNotEmpty())<form method="post" action="{{ route('recurring.standard', $project->id) }}">@csrf<button class="btn ghost">Add the usual work for {{ count($project->services) > 1 ? 'these services' : 'this service' }}</button></form>@endif</div>@endif
</section>
@if ($can)
@foreach ($rules->concat([new \App\Models\RecurringRule(['frequency' => 'monthly', 'priority' => 2, 'due_days' => 3, 'next_on' => \App\Support\Dates::inDays(1)])]) as $r)
    @php($key = $r->id ?? 'new')
    @php($mine = $failed && old('rule') === (string) $key)
    @php($v = fn ($f, $now) => $mine ? old($f) : $now)
    <dialog id="rule-{{ $key }}" class="dlg wide" aria-labelledby="rule-h-{{ $key }}" @if ($mine) data-autoopen @endif>
        <form method="post" action="{{ $r->id ? route('recurring.update', [$project->id, $r->id]) : route('recurring.store', $project->id) }}">@csrf @if ($r->id) @method('put') @endif<input type="hidden" name="rule" value="{{ $key }}">
            <header><h2 id="rule-h-{{ $key }}">{{ $r->id ? 'Edit recurring work' : 'Add recurring work' }}</h2><button type="button" class="x" data-close aria-label="Close"><x-icon name="close" /></button></header>
            @if ($mine)<p class="err" role="alert">{{ $errors->recurring->first() }}</p>@endif
            <x-field label="Task" name="title"><input name="title" required maxlength="200" value="{{ $v('title', $r->title) }}"></x-field>
            <div class="grid2">
                <x-field label="How often" name="frequency"><select name="frequency"><x-options :list="collect(config('teams.frequencies'))->map(fn ($f) => $f['label'])" :value="$v('frequency', $r->frequency)" /></select></x-field>
                <x-field label="Next task on" name="next_on"><input type="date" min="2000-01-01" max="2099-12-31" name="next_on" required value="{{ $v('next_on', $r->next_on->format('Y-m-d')) }}"></x-field>
                <x-field label="Days to finish it" name="due_days"><input type="number" name="due_days" min="0" max="90" required value="{{ $v('due_days', $r->due_days) }}"></x-field>
                <x-field label="Assign to" name="assignee_id"><select name="assignee_id"><x-options :list="$people->pluck('name', 'id')" :value="$v('assignee_id', $r->assignee_id)" empty="Nobody yet" /></select></x-field>
                <x-field label="Reviewer" name="reviewer_id"><select name="reviewer_id"><x-options :list="$people->pluck('name', 'id')" :value="$v('reviewer_id', $r->reviewer_id)" empty="No review needed" /></select></x-field>
                <x-field label="Priority" name="priority"><select name="priority"><x-options :list="config('teams.priorities')" :value="$v('priority', $r->priority)" /></select></x-field>
                <x-field label="Category" name="category"><select name="category"><x-options :list="config('teams.categories')" :value="$v('category', $r->category)" empty="None" /></select></x-field>
                @if (count($project->services) > 1)<x-field label="Service" name="service"><select name="service"><x-options :list="$project->serviceLabels()" :value="$v('service', $r->service)" /></select></x-field>@endif
                <x-field label="Estimate in hours" name="estimate_hours" optional><input type="number" name="estimate_hours" min="0" max="999" step="0.25" value="{{ $v('estimate_hours', $r->estimate_hours !== null ? (float) $r->estimate_hours : '') }}"></x-field>
            </div>
            <x-field label="Description" name="description" optional><textarea name="description" rows="3" maxlength="20000">{{ $v('description', $r->description) }}</textarea></x-field>
            @if ($project->organization_id)<label class="check"><input type="checkbox" name="client_visible" value="1" @checked($v('client_visible', $r->client_visible))><span><b>Client-visible</b><small>The client sees these tasks in their portal.</small></span></label>@endif
            <footer><button type="button" class="btn ghost" data-close>Cancel</button><button class="btn">{{ $r->id ? 'Save' : 'Add' }}</button></footer>
        </form>
        @if ($r->id)<form method="post" action="{{ route('recurring.destroy', [$project->id, $r->id]) }}" class="del" data-confirm="Stop {{ $r->title }} for good? Tasks already created stay.">@csrf @method('delete')<button class="link danger">Remove this recurring work</button></form>@endif
    </dialog>
@endforeach
@endif
