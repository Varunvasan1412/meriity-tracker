@props(['project'])
@php([$level, $label, $why, $score] = $project->health())
<li class="prow">
    <x-ring :value="$score ?? 0" :level="$level" :text="$score ?? '–'" :label="$score === null ? $label : $label.', health '.$score.' of 100'" />
    <div class="trow-main">
        <a href="{{ route('projects.show', $project->id) }}">{{ $project->name }}</a>
        <small>{{ $project->organization?->name ?? 'Internal' }} · {{ config("teams.project_statuses.{$project->status}") }} · {{ implode(', ', $project->serviceLabels()) }}</small>
    </div>
    <div class="health h-{{ $level }}"><b>{{ $label }}</b><small>{{ $why }}</small></div>
    <div class="prog"><progress max="100" value="{{ $project->progress() }}" aria-label="Progress"></progress><small>{{ $project->done_count }} of {{ $project->tasks_count }} done</small></div>
    <span class="due">{{ $project->due_date ? 'Due '.$project->due_date->format('j M Y') : 'No due date' }}</span>
    <x-avatar :user="$project->manager" />
</li>
