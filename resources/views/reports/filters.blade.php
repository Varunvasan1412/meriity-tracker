<form class="filters" action="{{ $action }}" data-auto data-period>
    @isset($first){{ $first }}@endisset
    <select name="period" aria-label="Period">@foreach (\App\Support\Report::PERIODS as $k => $l)<option value="{{ $k }}" @selected($f['period'] === $k)>{{ $l }}</option>@endforeach</select>
    <span class="dates" data-dates><input type="date" min="2000-01-01" max="2099-12-31" name="from" value="{{ $f['from'] }}" aria-label="From" @disabled($f['period'] !== 'custom')> <input type="date" min="2000-01-01" max="2099-12-31" name="to" value="{{ $f['to'] }}" aria-label="To" @disabled($f['period'] !== 'custom')></span>
    @isset($people)
        <select name="project" aria-label="Project"><x-options :list="$projects->pluck('name', 'id')" :value="$f['project'] ?? null" empty="Any project" /></select>
        <select name="client" aria-label="Client"><x-options :list="$clients->pluck('name', 'id')" :value="$f['client'] ?? null" empty="Any client" /></select>
        @if ($all)<select name="person" aria-label="Person"><x-options :list="$people->pluck('name', 'id')" :value="$f['person'] ?? null" empty="Everyone" /></select>@endif
        <x-service-filter :value="$f['service'] ?? null" />
        <select name="category" aria-label="Kind of work"><x-options :list="config('teams.categories')" :value="$f['category'] ?? null" empty="Any kind of work" /></select>
        <select name="priority" aria-label="Priority"><x-options :list="config('teams.priorities')" :value="$f['priority'] ?? null" empty="Any priority" /></select>
    @else
        <select name="client" aria-label="Client"><x-options :list="$clients->pluck('name', 'id')" :value="$f['client'] ?? null" empty="Choose a client" /></select>
        @if ($projects->isNotEmpty())<select name="project" aria-label="Project"><x-options :list="$projects->pluck('name', 'id')" :value="$f['project'] ?? null" empty="All their projects" /></select>@endif
    @endisset
    <button class="btn ghost sm">Apply</button>
</form>
