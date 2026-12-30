@extends('layouts.portal')
@section('title', $approval->title)
@section('content')
@php($a = $approval)
<div class="head"><div><p class="crumb"><a href="{{ route('portal.project', $a->project_id) }}">{{ $a->project->name }}</a></p><h1 class="long">{{ $a->title }}</h1><p class="lead">{{ $a->requester?->name ?? 'Meriity' }} asked for your approval, {{ \App\Support\Dates::stamp($a->created_at) }}.</p></div></div>
<div class="split">
    <div>
        @if ($a->message || $a->link)<section class="panel"><header><h2>What to look at</h2></header>
            @if ($a->message)<div class="prose pad">@text($a->message)</div>@endif
            @if ($a->link)<p class="pad"><a class="btn ghost" href="{{ $a->link }}" target="_blank" rel="noopener noreferrer">Open the work</a> <small class="where">{{ parse_url($a->link, PHP_URL_HOST) }}</small></p>@endif</section>@endif
        @if ($a->isOpen())
            <form method="post" action="{{ route('portal.answer', $a->id) }}" class="panel form answer">@csrf
                <h2>Your answer</h2>
                @if ($a->status === 'clarify')<p>You asked a question. The reply is in the conversation below. You can still approve or ask for changes.</p>@endif
                <fieldset class="choices"><legend class="sr">Your answer</legend>
                    @foreach (['approved' => ['Approve', 'It is right. Go ahead.', 'check'], 'changes' => ['Ask for changes', 'Tell us what to change.', 'edit'], 'clarify' => ['Ask a question', 'You need to know more first.', 'comment']] as $k => [$t, $d, $icon])
                        <label><input type="radio" name="answer" value="{{ $k }}" required @checked(old('answer') === $k)><span><x-icon :name="$icon" size="20" /><b>{{ $t }}</b><small>{{ $d }}</small></span></label>@endforeach
                </fieldset>@error('answer')<span class="err" role="alert">{{ $message }}</span>@enderror
                <x-field label="Your message" name="words" hint="Needed unless you approve."><textarea name="words" rows="4" maxlength="5000">{{ old('words') }}</textarea></x-field>
                <footer><button class="btn">Send your answer</button></footer>
            </form>
        @else
            <section class="panel"><header><h2>{{ ['approved' => 'Approved', 'changes' => 'Changes requested', 'withdrawn' => 'No longer needed'][$a->status] }}</h2><span class="end mute">{{ $a->decider?->name }}{{ $a->decided_at ? ', '.\App\Support\Dates::stamp($a->decided_at) : '' }}</span></header>
                @if ($a->answer)<div class="prose pad">@text($a->answer)</div>@else<p class="empty">{{ $a->status === 'withdrawn' ? 'We withdrew this request, so there is nothing to do.' : 'No message was added.' }}</p>@endif</section>
        @endif
        @include('portal.talk', ['subject' => $a->task, 'type' => 'tasks'])
    </div>
    <aside><section class="panel"><dl class="props">
        <div><dt>Answer</dt><dd>{{ $a->isOpen() ? 'Waiting for you' : config("teams.approval_statuses.{$a->status}") }}</dd></div>
        <div><dt>Work</dt><dd><a href="{{ route('portal.work', $a->task_id) }}">{{ $a->task->title }}</a></dd></div>
        <div><dt>Due</dt><dd>{{ $a->task->due_date?->format('D j M Y') ?? 'No date' }}</dd></div>
    </dl></section></aside>
</div>
@endsection
