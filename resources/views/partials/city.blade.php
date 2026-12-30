{{-- The night city from the opening of the Meriity website. The still picture shows at once; sign-in.js puts it in motion on computers and draws the glass card in front of it. --}}
<div class="city" aria-hidden="true">
    <picture><source media="(max-width: 767px)" srcset="{{ asset('brand/city-phone.webp') }}"><img src="{{ asset('brand/city.webp') }}" alt="" fetchpriority="high"></picture>
    <canvas data-city="{{ asset('brand/city.webp') }}" data-depth="{{ asset('brand/city-depth.png') }}"></canvas>
</div>
<script data-turbo-track="reload" src="{{ asset('js/sign-in.js') }}?v={{ @filemtime(public_path('js/sign-in.js')) }}" defer></script>
