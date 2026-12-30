{{-- The time now where the team works. The day is added when the places are on different dates. app.js keeps it moving. --}}
@php($clocks = collect(config('teams.clocks'))->map(fn ($zone) => now($zone)))
@php($days = $clocks->map->toDateString()->unique()->count() > 1)
<dl {{ $attributes->class('clocks') }} data-clocks aria-label="Time now">@foreach ($clocks as $place => $now)<div><dt>{{ $place }}</dt><dd><time data-zone="{{ $now->timezoneName }}">{{ $now->format($days ? 'D g:i a' : 'g:i a') }}</time></dd></div>@endforeach</dl>
