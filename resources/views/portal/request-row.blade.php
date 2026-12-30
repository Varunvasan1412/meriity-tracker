<li class="trow ask-row">
    <div class="trow-main"><a href="{{ route('portal.request', $i->id) }}">{{ $i->title }}</a><small>{{ $i->ref() }} · {{ \App\Http\Controllers\PortalController::ASKS[$i->type] ?? config("teams.issue_types.{$i->type}") }}</small></div>
    <x-client-status :value="$i->status" kind="issue" />
    <span class="due">{{ \App\Support\Dates::stamp($i->created_at) }}</span>
</li>
