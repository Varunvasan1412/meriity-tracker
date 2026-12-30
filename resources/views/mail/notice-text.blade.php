{!! $heading !!}

{!! $hello !!}

@foreach ($items as $i)
- {!! $i['title'] !!}
@if (! empty($i['body']))  {!! $i['body'] !!}
@endif
@if (! empty($i['url']))  {!! $i['url'] !!}
@endif
@endforeach
@if ($footnote)

{!! $footnote !!}
@endif

Open Meriity Teams: {!! url($forClient ? 'portal' : '/') !!}
You can turn these emails off under your account.
