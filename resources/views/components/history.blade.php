@props(['events', 'where' => false])
<ol class="history">
    @foreach ($events as $e)
        <li>
            <x-avatar :user="$e->user" />
            <div>
                <p><b>{{ $e->user?->name ?? 'System' }}</b> {{ $e->sentence() }}@if ($e->note)<q>{{ $e->note }}</q>@endif</p>
                <small>{{ \App\Support\Dates::stamp($e->created_at) }}@if ($where)
                    @if ($e->task) · @if ($e->task->trashed()){{ $e->task->ref() }} {{ $e->task->title }}@else<a href="{{ route('tasks.show', $e->task_id) }}">{{ $e->task->ref() }} {{ $e->task->title }}</a>@endif
                    @elseif ($e->issue) · <a href="{{ route('issues.show', $e->issue_id) }}">{{ $e->issue->ref() }} {{ $e->issue->title }}</a>
                    @elseif ($e->relationLoaded('project') && $e->project) · <a href="{{ route('projects.show', $e->project_id) }}">{{ $e->project->name }}</a>@endif
                @endif</small>
            </div>
        </li>
    @endforeach
</ol>
