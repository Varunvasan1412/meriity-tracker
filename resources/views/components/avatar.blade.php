@props(['user' => null, 'name' => false])
@if ($user)
<span class="person"><span class="av av-{{ $user->id % 6 }}" @if(! $name) title="{{ $user->name }}" @endif aria-hidden="{{ $name ? 'true' : 'false' }}">{{ $user->initials() }}</span>@if ($name)<span class="person-name">{{ $user->name }}@if ($user->is_active === false) <small>switched off</small>@endif</span>@endif</span>
@else
<span class="person"><span class="av av-none" title="Unassigned">?</span>@if ($name)<span class="person-name mute">Unassigned</span>@endif</span>
@endif
