@props(['task', 'assignee' => true, 'project' => true, 'why' => null])
<li class="trow">
    <x-priority :level="$task->priority" />
    <div class="trow-main">
        <a href="{{ route('tasks.show', $task->id) }}">{{ $task->title }}</a>
        <small>{{ $task->ref() }}@if ($project) · {{ $task->project->name }}@if ($task->project->organization) · {{ $task->project->organization->name }}@endif @endif @if (count($task->project->services) > 1) · {{ $task->project->serviceLabels()[$task->service] ?? '' }}@endif @if ($why) · <b>{{ $why }}</b>@endif</small>
    </div>
    <x-status :value="$task->status" />
    <x-due :task="$task" />
    @if ($assignee)<x-avatar :user="$task->assignee" />@endif
</li>
