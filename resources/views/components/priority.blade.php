@props(['level'])
<span class="pri pri-{{ $level }}"><svg class="icon" width="14" height="14" viewBox="0 0 14 14" aria-hidden="true">@foreach ([[0, 9, 5], [3.7, 6, 8], [7.4, 3, 11], [11.1, 0, 14]] as $i => [$x, $y, $h])<rect @class(['f' => $i < 4 - $level]) x="{{ $x }}" y="{{ $y }}" width="2.6" height="{{ $h }}" rx="1"/>@endforeach</svg><span>{{ config("teams.priorities.$level") }}</span></span>
