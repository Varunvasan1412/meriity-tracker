@extends('layouts.portal')
@section('title', 'New request')
@section('content')
<div class="head"><div><h1>What do you need?</h1></div></div>
<form method="post" action="{{ route('portal.request.store') }}" enctype="multipart/form-data" class="split">@csrf
    <div class="panel form">
    <fieldset class="choices four"><legend class="sr">What do you need?</legend>
        @foreach (['bug' => ['Something doesn\'t work or looks wrong.', 'issues'], 'change' => ['Text, pictures, prices, layout.', 'edit'], 'feature' => ['A page, a feature, a campaign.', 'plus'], 'question' => ['Anything about your projects.', 'comment']] as $k => [$d, $icon])
            <label><input type="radio" name="type" value="{{ $k }}" required @checked(old('type', request('type')) === $k)><span><x-icon :name="$icon" size="20" /><b>{{ \App\Http\Controllers\PortalController::ASKS[$k] }}</b><small>{{ $d }}</small></span></label>@endforeach
    </fieldset>@error('type')<span class="err" role="alert">{{ $message }}</span>@enderror
    <x-field label="In one line" name="title"><input name="title" required maxlength="200" value="{{ old('title') }}"></x-field>
    <x-field label="Tell us more" name="description" hint="For a problem: what you did, and what happened."><textarea name="description" rows="5" required maxlength="20000">{{ old('description') }}</textarea></x-field>
    <x-field label="What should happen instead?" name="expected" optional><textarea name="expected" rows="2" maxlength="5000">{{ old('expected') }}</textarea></x-field>
    </div>
    <aside><section class="panel form"><h2>If it helps</h2>
        <x-field label="Which page?" name="page_url" optional><input type="text" inputmode="url" autocapitalize="none" spellcheck="false" name="page_url" maxlength="500" value="{{ old('page_url') }}" placeholder="www.example.com"></x-field>
        @if ($projects->isNotEmpty())<x-field label="Project" name="project_id" optional><select name="project_id"><x-options :list="$projects->pluck('name', 'id')" :value="old('project_id', $projects->count() === 1 ? $projects->first()->id : null)" empty="Not sure" /></select></x-field>@endif
        <x-field label="How urgent is it?" name="severity"><select name="severity" required><x-options :list="\App\Http\Controllers\PortalController::URGENCY" :value="old('severity', 2)" /></select></x-field>
        <x-field label="Screenshots or files" name="files" optional hint="Up to 10, {{ config('teams.upload_max_mb') }} MB each."><input type="file" name="files[]" multiple accept=".{{ implode(',.', config('teams.upload_types')) }}"></x-field>
    @error('files.*')<span class="err" role="alert">{{ $message }}</span>@enderror
    </section>
    <footer><a class="btn ghost" href="{{ route('portal.requests') }}">Cancel</a><button class="btn">Send request</button></footer></aside>
</form>
@endsection
