{{-- Files and comments, the same on tasks and issues. --}}
@props(['subject', 'type'])
@php($me = auth()->user())
<section class="panel" id="files">
    <header><h2>Files</h2></header>
    @if ($subject->attachments->isNotEmpty())
        <ul class="files">
            @foreach ($subject->attachments as $f)
                <li>
                    <x-icon name="file" />
                    <a href="{{ route('files.show', $f->id) }}" target="_blank" rel="noopener">{{ $f->name }}</a>
                    <small>{{ $f->sizeLabel() }} · {{ $f->user?->name }}@unless ($f->is_internal) · <b>client-visible</b>@endunless</small>
                    @if ($f->user_id === $me->id || $me->allows('assign'))
                        <form method="post" action="{{ route('files.destroy', $f->id) }}" data-confirm="Remove {{ $f->name }}? This can't be undone.">@csrf @method('delete')<button class="link danger">Remove</button></form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
    <form method="post" action="{{ route('files.store', [$type, $subject->id]) }}" enctype="multipart/form-data" class="upload">
        @csrf
        <input type="file" name="files[]" multiple required aria-label="Choose files" accept=".{{ implode(',.', config('teams.upload_types')) }}">
        <select name="visibility" aria-label="Who can see these files"><option value="internal">Internal only</option><option value="client">Client-visible</option></select>
        <button class="btn ghost sm">Attach</button>
        @foreach (['files', 'files.*'] as $k) @error($k)<span class="err" role="alert">{{ $message }}</span>@enderror @endforeach
    </form>
</section>
<section class="panel" id="comments">
    <header><h2>Discussion</h2></header>
    @forelse ($subject->comments as $c)
        <article @class(['comment', 'client' => ! $c->is_internal])>
            <x-avatar :user="$c->user" />
            <div>
                <p class="by"><b>{{ $c->user?->name ?? 'Former member' }}</b> <small>{{ \App\Support\Dates::stamp($c->created_at) }}</small>@unless ($c->is_internal)<span class="tag">Client-visible</span>@endunless</p>
                <div class="prose">@text($c->body)</div>
            </div>
        </article>
    @empty
        <p class="empty">No comments yet.</p>
    @endforelse
    <form method="post" action="{{ route('comments.store', [$type, $subject->id]) }}" class="reply" data-visibility>
        @csrf
        <textarea name="body" data-draft="{{ $me->id }}/{{ $type }}/{{ $subject->id }}" rows="3" required maxlength="10000" placeholder="Write a comment" aria-label="Comment">{{ old('body') }}</textarea>
        @error('body')<span class="err" role="alert">{{ $message }}</span>@enderror
        <div class="reply-foot">
            <fieldset class="seg"><legend class="sr">Who can see this comment</legend>
                <label><input type="radio" name="visibility" value="internal" checked><span>Internal note</span></label>
                <label><input type="radio" name="visibility" value="client"><span>Client-visible</span></label>
            </fieldset>
            <button class="btn ghost sm">Comment</button>
        </div>
    </form>
</section>
