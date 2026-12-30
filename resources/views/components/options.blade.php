@props(['list', 'value' => null, 'empty' => null])
@if ($empty !== null)<option value="">{{ $empty }}</option>@endif
@foreach ($list as $k => $v)<option value="{{ $k }}" @selected((string) $value !== '' && (string) $k === (string) $value)>{{ $v }}</option>@endforeach
