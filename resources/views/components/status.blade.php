@props(['value', 'kind' => 'task', 'text' => null])
@php($shape = [
    'backlog' => '<circle cx="7" cy="7" r="5.6" stroke-dasharray="2 2"/>',
    'ready' => '<circle cx="7" cy="7" r="5.6"/>', 'new' => '<circle cx="7" cy="7" r="5.6"/>',
    'in_progress' => '<circle cx="7" cy="7" r="5.6"/><path d="M7 3.600a3.400 3.400 0 0 1 0 6.800z" fill="currentColor" stroke="none"/>', 'accepted' => '<circle cx="7" cy="7" r="5.6"/><path d="M7 3.600V7h3.400A3.400 3.400 0 0 0 7 3.600z" fill="currentColor" stroke="none"/>',
    'under_review' => '<circle cx="7" cy="7" r="5.6"/><path d="M7 7V3.600A3.400 3.400 0 1 1 3.600 7z" fill="currentColor" stroke="none"/>', 'triage' => '<circle cx="7" cy="7" r="5.6"/><circle cx="7" cy="7" r="1.8" fill="currentColor" stroke="none"/>',
    'client_review' => '<circle cx="7" cy="7" r="5.6"/><path d="M7 4v3l2 1.500"/>', 'needs_info' => '<circle cx="7" cy="7" r="5.6"/><path d="M7 4v3l2 1.500"/>',
    'changes_requested' => '<path d="M11.800 4.500A5.600 5.600 0 1 0 12.600 7"/><path d="M12.300 1.600v3h-3"/>',
    'blocked' => '<circle cx="7" cy="7" r="5.6"/><path d="M4.500 7h5" stroke-width="2"/>', 'declined' => '<circle cx="7" cy="7" r="5.6"/><path d="m5 5 4 4M9 5 5 9"/>',
    'completed' => '<circle cx="7" cy="7" r="6.300" fill="currentColor" stroke="none"/><path d="m4.300 7.200 1.900 1.900 3.600-3.900" stroke="var(--card)" stroke-width="1.700"/>', 'resolved' => '<circle cx="7" cy="7" r="6.300" fill="currentColor" stroke="none"/><path d="m4.300 7.200 1.900 1.900 3.600-3.900" stroke="var(--card)" stroke-width="1.700"/>',
][$value] ?? '<circle cx="7" cy="7" r="5.6"/>')
<span class="st st-{{ $value }}"><svg class="icon" width="15" height="15" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $shape !!}</svg>{{ $text ?? config("teams.{$kind}_statuses.$value") }}</span>
