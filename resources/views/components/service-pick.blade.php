@props(['projects', 'name' => 'service', 'value' => null])
{{-- Which of the project's services a new task is for. app.js fills it from the project chosen beside it, and shows it only when there is a choice. --}}
@php($choices = $projects->filter(fn ($p) => count($p->services) > 1)->mapWithKeys(fn ($p) => [$p->id => $p->serviceLabels()]))
<select name="{{ $name }}" {{ $attributes }} data-services-of="{{ $choices->toJson() }}" data-value="{{ $value }}" disabled></select>
