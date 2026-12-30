{{-- Ten segments: how full something is. Over 100 stays full; the number beside it says how far over. --}}
@props(['value', 'level' => null, 'label', 'of' => 10])
@php($on = $value > 0 ? max(1, min($of, (int) round($value / 100 * $of))) : 0)
<span {{ $attributes->class(['meter', "l-$level" => $level]) }} role="img" aria-label="{{ $label }}" title="{{ $label }}">@for ($i = 0; $i < $of; $i++)<i @class(['on' => $i < $on])></i>@endfor</span>
