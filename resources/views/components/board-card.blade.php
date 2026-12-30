@props(['task', 'project', 'service' => null])
<li class="card" data-id="{{ $task->id }}" data-url="{{ route('tasks.move', $task->id) }}" @if (auth()->user()->allows('assign') || in_array(auth()->id(), [$task->assignee_id, $task->reviewer_id])) draggable="true" @endif>
    <a href="{{ route('tasks.show', $task->id) }}" draggable="false">{{ $task->title }}</a>
    @if ($task->status === 'blocked')<p class="why">{{ config("teams.blocked_reasons.{$task->blocked_reason}") }}</p>@endif
    @if (! $service && count($project->services) > 1)<p class="svc">{{ $project->serviceLabels()[$task->service] ?? '' }}</p>@endif
    <div class="card-foot"><x-priority :level="$task->priority" />@if ($task->due_date)<x-due :task="$task" />@endif<span class="bits">@if ($task->comments_count)<span title="Comments"><x-icon name="comment" size="14" />{{ $task->comments_count }}</span>@endif @if ($task->attachments_count)<span title="Files"><x-icon name="file" size="14" />{{ $task->attachments_count }}</span>@endif</span><x-avatar :user="$task->assignee" /></div>
</li>
