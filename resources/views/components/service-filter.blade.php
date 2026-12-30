@props(['value' => null, 'project' => null])
{{-- Only the services this person's projects use, so nothing in the list leads to an empty page. --}}
@php($used = $project ? $project->services : \App\Models\Project::visibleTo(auth()->user())->pluck('services')->flatten()->unique()->all())
<select name="service" aria-label="Service"><x-options :list="array_map(fn ($s) => $s['label'], array_filter(config('teams.services'), fn ($k) => in_array($k, $used, true) || $k === $value, ARRAY_FILTER_USE_KEY))" :value="$value" empty="Any service" /></select>
