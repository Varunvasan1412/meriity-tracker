{{-- Columns from [label, number, full label]. The last one is "now" unless told otherwise. --}}
@props(['rows', 'label', 'now' => null])
@php($max = max(1, ...array_column($rows, 1)))
@php($now ??= count($rows) - 1)
<ol {{ $attributes->class('bars') }} aria-label="{{ $label }}">
    @foreach ($rows as $i => $r)
        <li @class(['now' => $i === $now]) title="{{ $r[2] ?? $r[0] }}: {{ $r[1] }}"><span class="col-b"><b>{{ $r[1] }}</b><i class="h{{ $r[1] ? max(1, (int) round($r[1] / $max * 15)) : 0 }}"></i></span><small>{{ $r[0] }}</small></li>
    @endforeach
</ol>
