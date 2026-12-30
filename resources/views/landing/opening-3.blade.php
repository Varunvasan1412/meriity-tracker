{{-- Opening 3: the quiet city from the sign-in page, with everything that matters in one place on the left. --}}
<section class="opening op op3" data-op="3">
    <picture class="view"><source media="(max-width: 759px)" srcset="{{ asset('brand/city-phone.webp') }}"><img src="{{ asset('brand/city.webp') }}" alt="" fetchpriority="high"></picture>
    <div class="op-left"><h1>The app for <br>working with Meriity.</h1>
        <p class="op-say">Clients ask, follow and approve their work here. Our team plans it and gets it done here.</p>
        <div class="go"><a class="btn" href="{{ route('login') }}">Sign in<x-icon name="go" size="18" /></a><a class="btn ghost" href="#request">See how it works</a></div></div>
</section>
