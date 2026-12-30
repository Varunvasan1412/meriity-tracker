@php($pct = $p->shared_count ? (int) round($p->shared_done_count / $p->shared_count * 100) : 0)
<div class="proj">
    <x-ring :value="$pct" :text="$p->shared_count ? $pct.'%' : '–'" :label="$p->shared_count ? $pct.'% done' : 'Not started'" />
    <div class="trow-main"><a href="{{ route('portal.project', $p->id) }}">{{ $p->name }}</a><small>{{ $p->shared_count ? $p->shared_done_count.' of '.$p->shared_count.' done' : 'The plan will show here' }}</small></div>
    <span class="due">{{ $p->status === 'completed' ? 'Finished' : ($p->status === 'on_hold' ? 'On hold' : ($p->due_date ? 'Due '.$p->due_date->format('j M Y') : '')) }}</span>
</div>
