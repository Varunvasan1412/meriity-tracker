<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="{{ empty($dark) && request()->cookie('theme') === 'light' ? '#F2F2F3' : '#0E0E10' }}">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@hasSection('title')@yield('title') · @endif Meriity Teams</title>
<link rel="icon" href="{{ asset('brand/mark.svg') }}" type="image/svg+xml">
<link rel="stylesheet" data-turbo-track="reload" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) }}">
<script src="{{ asset('js/turbo.js') }}?v={{ @filemtime(public_path('js/turbo.js')) }}" defer data-turbo-track="reload"></script>
<script data-turbo-track="reload" src="{{ asset('js/app.js') }}?v={{ @filemtime(public_path('js/app.js')) }}" defer></script>
