@props(['issue', 'client' => true, 'why' => null, 'mark' => null])
<li @class(['trow', 'unseen' => $mark])>
    <x-priority :level="$issue->severity" />
    <div class="trow-main">
        <a href="{{ route('issues.show', $issue->id) }}">{{ $issue->title }}</a>
        <small>{{ $issue->ref() }} · {{ config("teams.issue_types.{$issue->type}") }}@if ($client) · {{ $issue->organization->name }}@endif @if ($mark) · <b class="hot">{{ $mark }}</b>@endif @if ($why) · <b>{{ $why }}</b>@endif</small>
    </div>
    <x-status :value="$issue->status" kind="issue" />
    <span class="due">{{ \App\Support\Dates::stamp($issue->created_at) }}</span>
    <x-avatar :user="$issue->owner" />
</li>
