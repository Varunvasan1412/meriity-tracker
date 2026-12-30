<option value="">{{ $empty }}</option>
@foreach ($projects as $p)<option value="{{ $p->id }}" data-client="{{ $p->organization_id }}" @selected((string) $value === (string) $p->id)>{{ $p->name }}</option>@endforeach
