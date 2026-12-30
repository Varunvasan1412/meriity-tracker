@php($hands = auth()->user()->allows('assign'))
@php($help = \App\Support\NotesHelp::for($hands))
<dialog id="how" class="dlg" aria-labelledby="how-h">
    <header><h2 id="how-h">How to write this</h2><button type="button" class="x" data-close aria-label="Close"><x-icon name="close" /></button></header>
    <p>Write one task on each line. This order works best:</p>
    <p class="say-it"><b>{{ $help['format'] }}</b></p>
    <p>For example, with made-up names. Type {{ $hands ? 'your own projects and people' : 'your own project names' }} instead:</p>
    <ul class="ways">@foreach ($help['examples'] as $e)<li>{{ $e }}</li>@endforeach</ul>
    <dl class="rules">
        <div><dt>Project</dt><dd>Its full name, anywhere in the line. Capitals don't matter.</dd></div>
        @if ($hands)<div><dt>Person</dt><dd>Their first name at the start ("Asha to…"), at the end ("for Asha"), or as @Asha. Short forms aren't found.</dd></div>@endif
        <div><dt>Date</dt><dd>today, tomorrow, Friday, next week, 5 Jan or 5/1 (day first).</dd></div>
        <div><dt>Priority</dt><dd>"urgent" or "asap" is Critical, "important" is High, "no rush" is Low. Anything else is Normal.</dd></div>
        <div><dt>Time</dt><dd>"2 hours" sets the estimate.</dd></div>
    </dl>
    <p class="hint">{{ $hands ? 'If something is missed, you can fix it before the tasks are created.' : 'These become your own tasks. If something is missed, you can fix it before they are created.' }}</p>
</dialog>
