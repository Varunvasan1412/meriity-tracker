{{-- A number from 0 to 100, drawn. --}}
@props(['value', 'level' => null, 'size' => 50, 'label', 'text' => null])
@php([$v, $r] = [max(0, min(100, (int) $value)), ($size - 6) / 2])
@php($c = 2 * M_PI * $r)
<span {{ $attributes->class(['ring', "l-$level" => $level, 'big' => $size > 70]) }} role="img" aria-label="{{ $label }}" title="{{ $label }}">
    <svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 {{ $size }} {{ $size }}" aria-hidden="true"><circle cx="{{ $size / 2 }}" cy="{{ $size / 2 }}" r="{{ $r }}" stroke-width="5"/>@if ($v)<circle class="v" cx="{{ $size / 2 }}" cy="{{ $size / 2 }}" r="{{ $r }}" stroke-width="5" stroke-dasharray="{{ round($c * $v / 100, 2) }} {{ round($c, 2) }}"/>@endif</svg>
    <span aria-hidden="true">{{ $text ?? $v }}</span>
</span>
