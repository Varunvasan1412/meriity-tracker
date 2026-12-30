@foreach (['ok', 'error', 'info'] as $k)
    @if (session($k))
        <div class="flash {{ $k }}" role="{{ $k === 'error' ? 'alert' : 'status' }}">{{ session($k) }}@if ($k === 'ok' && session('ok_link')) <a href="{{ session('ok_link') }}">{{ session('ok_text', 'Open it') }}</a>@endif</div>
    @endif
@endforeach
