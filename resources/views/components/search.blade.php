@props(['value' => '', 'label'])
{{-- The search box of a page's filters: always first, and the wording says what it searches. --}}
<span class="search" role="search"><x-icon name="search" /><input type="search" name="q" value="{{ is_string($value) ? $value : '' }}" placeholder="{{ $label }}" aria-label="{{ $label }}"></span>
