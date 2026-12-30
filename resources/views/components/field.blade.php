@props(['label', 'name', 'hint' => null, 'bag' => 'default', 'optional' => false])
@php($err = $errors->getBag($bag)->first($name))
<label {{ $attributes->class(['field', 'has-err' => $err]) }}>
    <span class="lbl">{{ $label }}@if ($optional) <em>optional</em>@endif</span>
    {{ $slot }}
    @if ($hint)<span class="hint">{{ $hint }}</span>@endif
    @if ($err)<span class="err" role="alert">{{ $err }}</span>@endif
</label>
