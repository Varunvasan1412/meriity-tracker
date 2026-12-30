@php([$org, $a] = [$task->project->organization, $task->approvals->first()])
<section class="panel" id="approval"><header><h2>Client approval</h2>@if ($a?->isOpen())<span class="end mute">since {{ $a->created_at->format('j M') }}</span>@endif</header>
    @if ($a?->isOpen())
        <div class="pad"><p>{{ $org->name }} {{ $a->status === 'clarify' ? 'asked a question about' : 'has been asked to approve' }} "{{ $a->title }}".</p>
            @if ($a->status === 'clarify' && $a->answer)<p class="quote">{{ $a->answer }}</p><p class="hint">Reply with a client-visible comment.</p>@endif</div>
        @if (auth()->user()->allows('assign'))
            <form method="post" action="{{ route('approvals.answer', $a->id) }}" class="pad">@csrf
                <x-field label="Did they answer another way?" name="words" hint="Record what they said by phone, message or email."><input name="words" maxlength="5000" value="{{ old('words') }}"></x-field>
                <div class="acts"><button class="btn ghost sm" name="answer" value="approved">They approved</button><button class="btn ghost sm" name="answer" value="changes">They want changes</button></div></form>
            <form method="post" action="{{ route('approvals.withdraw', $a->id) }}" class="pad" data-confirm="Withdraw this request? The client no longer has to answer.">@csrf @method('delete')<button class="link danger">Withdraw the request</button></form>
        @endif
    @else
        <div class="pad">@if ($a)<p><b>{{ config("teams.approval_statuses.{$a->status}") }}</b> {{ $a->decider ? 'by '.$a->decider->name.',' : '' }} {{ \App\Support\Dates::stamp($a->decided_at) }}</p>@if ($a->answer)<p class="quote">{{ $a->answer }}</p>@endif @else<p class="mute">Not asked yet.</p>@endif
            @if (auth()->user()->allows('assign') && $task->isOpen())<p class="after-s"><button type="button" class="btn ghost sm" data-open="ask-client">Ask {{ $org->name }} to approve</button></p>@endif</div>
    @endif
</section>
@if (auth()->user()->allows('assign') && ! $a?->isOpen())
<dialog id="ask-client" class="dlg" aria-labelledby="ask-h" @if ($errors->approval->any()) data-autoopen @endif><form method="post" action="{{ route('approvals.store', $task->id) }}">@csrf
    <header><h2 id="ask-h">Ask {{ $org->name }} to approve</h2><button type="button" class="x" data-close aria-label="Close"><x-icon name="close" /></button></header>
    @php($old = fn ($k, $or = '') => $errors->approval->any() ? old($k) : $or)
    <p class="hint">This makes the task client-visible and moves it to Client review.</p>
    <x-field label="What are they approving?" name="title" bag="approval"><input name="title" required maxlength="200" value="{{ $old('title', $task->title) }}"></x-field>
    <x-field label="Message" name="message" bag="approval" optional><textarea name="message" rows="4" maxlength="5000">{{ $old('message') }}</textarea></x-field>
    <x-field label="Link to the work" name="link" bag="approval" optional><input type="text" inputmode="url" autocapitalize="none" spellcheck="false" name="link" maxlength="500" placeholder="www.example.com" value="{{ $old('link') }}"></x-field>
    <x-field label="When they approve" name="then_status" bag="approval"><select name="then_status"><x-options :list="['completed' => 'Mark the task completed', 'in_progress' => 'Move it back to In progress for the next step']" :value="$old('then_status', 'completed')" /></select></x-field>
    <footer><button type="button" class="btn ghost" data-close>Cancel</button><button class="btn">Send to the client</button></footer>
</form></dialog>
@endif
