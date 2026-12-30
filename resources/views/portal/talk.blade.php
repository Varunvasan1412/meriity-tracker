{{-- Conversation and files, as a client sees them. The controller has already left out anything internal. --}}
@php($files = $subject->attachments)
<section class="panel" id="comments"><header><h2>Conversation</h2></header>
    @forelse ($subject->comments as $c)
        <article class="comment"><x-avatar :user="$c->user" /><div><p class="by"><b>{{ $c->user?->name ?? 'Former member' }}</b> <small>{{ $c->user?->isClient() ? '' : 'Meriity, ' }}{{ \App\Support\Dates::stamp($c->created_at) }}</small></p><div class="prose">@text($c->body)</div></div></article>
    @empty<p class="empty">Nothing here yet. Ask a question or add something we should know.</p>@endforelse
    <form method="post" action="{{ route('comments.store', [$type, $subject->id]) }}" class="reply">@csrf
        <textarea name="body" rows="3" required maxlength="10000" placeholder="Write a message" aria-label="Message">{{ old('body') }}</textarea>
        @error('body')<span class="err" role="alert">{{ $message }}</span>@enderror
        <div class="reply-foot"><span class="hint">The Meriity team and your colleagues can read this.</span><button class="btn ghost sm">Send</button></div>
    </form>
</section>
<section class="panel" id="files"><header><h2>Files</h2></header>
    @if ($files->isNotEmpty())<ul class="files">@foreach ($files as $f)<li><x-icon name="file" /><a href="{{ route('files.show', $f->id) }}" target="_blank" rel="noopener">{{ $f->name }}</a><small>{{ $f->sizeLabel() }} · {{ $f->user?->name }}</small>
        @if ($f->user_id === auth()->id())<form method="post" action="{{ route('files.destroy', $f->id) }}" data-confirm="Remove {{ $f->name }}? This can't be undone.">@csrf @method('delete')<button class="link danger">Remove</button></form>@endif</li>@endforeach</ul>@endif
    <form method="post" action="{{ route('files.store', [$type, $subject->id]) }}" enctype="multipart/form-data" class="upload">@csrf<input type="file" name="files[]" multiple required aria-label="Choose files" accept=".{{ implode(',.', config('teams.upload_types')) }}"><button class="btn ghost sm">Attach</button>
        @foreach (['files', 'files.*'] as $k) @error($k)<span class="err" role="alert">{{ $message }}</span>@enderror @endforeach</form>
</section>
