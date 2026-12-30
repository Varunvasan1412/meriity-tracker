@if ($paginator->hasPages())
<nav class="pages" aria-label="Pages">
    @if ($paginator->onFirstPage())<span></span>@else<a class="btn ghost sm" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>@endif
    <span class="mute">Page {{ $paginator->currentPage() }}@if (method_exists($paginator, 'lastPage')) of {{ $paginator->lastPage() }}@endif</span>
    @if ($paginator->hasMorePages())<a class="btn ghost sm" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>@else<span></span>@endif
</nav>
@endif
