{{-- Client sign-ins. Used by managers on the client's page and by a client admin in the portal. --}}
@if (session('temp_password'))
    <section class="panel secret"><h2>Temporary password</h2><p>Give this to {{ session('temp_for.name') }} with their email address, {{ session('temp_for.email') }}, and the address of this site: {{ url('/') }}. They'll choose their own password when they sign in. It won't be shown again.</p><p class="pw"><code>{{ session('temp_password') }}</code><button type="button" class="btn ghost sm" data-copy="{{ session('temp_password') }}">Copy</button></p></section>
@endif
<section class="panel" id="people"><header><h2>Sign-ins</h2><button type="button" class="btn ghost sm end" data-open="add-person">Add someone</button></header>
    @if ($people->isEmpty())<p class="empty">Nobody can sign in yet. Add the person you work with most.</p>
    @else<ul class="people">@foreach ($people as $p)
        <li><x-avatar :user="$p" /><div class="trow-main"><b>{{ $p->name }}</b><small>{{ $p->email }} · {{ $p->is_active ? ($p->last_login_at ? 'last here '.\App\Support\Dates::stamp($p->last_login_at) : 'hasn\'t signed in yet') : 'switched off' }}</small></div>
            @if ($p->id === auth()->id())<small>You</small>
            @else
                <form method="post" action="{{ route("$base.update", [...$args, 'person' => $p->id]) }}" class="mini">@csrf @method('patch')<select name="role" aria-label="Role of {{ $p->name }}"><x-options :list="collect(\App\Models\User::clientRoles())->map(fn ($r) => $r['label'])" :value="$p->role" /></select><select name="is_active" aria-label="Can {{ $p->name }} sign in?"><x-options :list="[1 => 'Can sign in', 0 => 'Switched off']" :value="(int) $p->is_active" /></select><button class="btn ghost sm">Save</button></form>
                <form method="post" action="{{ route("$base.reset", [...$args, 'person' => $p->id]) }}" data-confirm="Reset {{ $p->name }}'s password? They'll be signed out everywhere.">@csrf<button class="link">Reset password</button></form>
            @endif</li>@endforeach</ul>@endif
</section>
<dialog id="add-person" class="dlg" aria-labelledby="ap-h" @if ($errors->person->any()) data-autoopen @endif><form method="post" action="{{ route("$base.store", $args) }}">@csrf
    <header><h2 id="ap-h">Add someone</h2><button type="button" class="x" data-close aria-label="Close"><x-icon name="close" /></button></header>
    <x-field label="Name" name="name" bag="person"><input name="name" required maxlength="120" value="{{ $errors->person->any() ? old('name') : '' }}"></x-field>
    <x-field label="Email" name="email" bag="person"><input type="email" name="email" required maxlength="190" value="{{ $errors->person->any() ? old('email') : '' }}"></x-field>
    <fieldset class="roles"><legend>Role</legend>@foreach (\App\Models\User::clientRoles() as $k => $r)<label class="check"><input type="radio" name="role" value="{{ $k }}" required @checked(($errors->person->any() ? old('role') : 'client_member') === $k)><span><b>{{ $r['label'] }}</b><small>{{ $r['summary'] }}</small></span></label>@endforeach</fieldset>
    <footer><button type="button" class="btn ghost" data-close>Cancel</button><button class="btn">Create sign-in</button></footer>
</form></dialog>
