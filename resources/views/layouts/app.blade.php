@use('App\Services\Seo')
@php
    // Pages set: title, meta_description, and optionally robots, canonical, og_image.
    // Section text arrives HTML-escaped; Seo::plain() undoes that so it's escaped only once.
    $salon = setting('salon_name', 'Salon');
    $pageTitle = Seo::plain($__env->yieldContent('title'));
    $fullTitle = $pageTitle !== '' ? $pageTitle . ' · ' . $salon : Seo::homeTitle();
    $metaDescription = \Illuminate\Support\Str::limit(
        Seo::plain($__env->yieldContent('meta_description')) ?: Seo::plain(setting('meta_description') ?: setting('salon_tagline', 'Book your next salon appointment online.')),
        160, '…');
    $robots = Seo::plain($__env->yieldContent('robots')) ?: 'index, follow, max-image-preview:large';
    // Query strings (?service=3, ?category=…) are views of the same page, so they point back to it.
    $canonical = Seo::plain($__env->yieldContent('canonical')) ?: url()->current();
    $ogImage = Seo::plain($__env->yieldContent('og_image')) ?: Seo::defaultImage();
    $googleVerification = Seo::verificationToken(setting('google_site_verification'));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $fullTitle])
    <meta name="description" content="{{ $metaDescription }}">
    <meta name="robots" content="{{ $robots }}">
    <link rel="canonical" href="{{ $canonical }}">
    @if($googleVerification)<meta name="google-site-verification" content="{{ $googleVerification }}">@endif
    <meta property="og:site_name" content="{{ $salon }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $pageTitle ?: $fullTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta name="twitter:title" content="{{ $pageTitle ?: $fullTitle }}">
    <meta name="twitter:description" content="{{ $metaDescription }}">
    @if($ogImage)
        <meta property="og:image" content="{{ $ogImage }}">
        <meta property="og:image:alt" content="{{ $pageTitle ?: $salon }}">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:image" content="{{ $ogImage }}">
    @else
        <meta name="twitter:card" content="summary">
    @endif
    @if($logo = Seo::logoUrl())<link rel="apple-touch-icon" href="{{ $logo }}">@endif
    <link rel="sitemap" type="application/xml" href="{{ route('sitemap') }}">
    @stack('head')
</head>
<body class="site">
<a class="skip-link" href="#main">Skip to content</a>

<header class="site-header">
    <div class="container">
        <a class="brand brand-wordmark" href="{{ route('home') }}" aria-label="{{ $salon }} home">
            <span class="brand-name">{{ $salon }}</span>
        </a>

        @php $hasOffers = app(\App\Services\OfferPricing::class)->showing()->isNotEmpty(); @endphp
        <nav class="site-nav" aria-label="Main">
            <a class="nav-link" href="{{ route('home') }}" @if(request()->routeIs('home')) aria-current="page" @endif>Home</a>
            <a class="nav-link" href="{{ route('services') }}" @if(request()->routeIs('services', 'services.category')) aria-current="page" @endif>Services</a>
            @if($hasOffers)<a class="nav-link" href="{{ route('offers') }}" @if(request()->routeIs('offers')) aria-current="page" @endif>Offers</a>@endif
            <a class="nav-link" href="{{ route('gallery') }}" @if(request()->routeIs('gallery')) aria-current="page" @endif>Gallery</a>
            <a class="nav-link" href="{{ route('booking.manage') }}" @if(request()->routeIs('booking.manage', 'booking.lookup', 'booking.cancel', 'booking.edit')) aria-current="page" @endif>My booking</a>
            <a class="nav-link" href="{{ route('home') }}#visit">Contact</a>
        </nav>

        <div class="header-actions">
            @include('partials.theme-toggle')
            <a href="{{ route('booking') }}" class="btn btn-primary hide-mobile">Book now</a>
            <button type="button" class="btn btn-ghost btn-icon nav-toggle" data-toggle-target="mobile-nav" aria-controls="mobile-nav" aria-expanded="false" aria-label="Open menu">
                <i class="fa-solid fa-bars" aria-hidden="true"></i>
            </button>
        </div>
    </div>
</header>

<nav class="mobile-nav" id="mobile-nav" aria-label="Mobile" hidden>
    <a class="nav-link" href="{{ route('home') }}">Home <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
    <a class="nav-link" href="{{ route('services') }}">Services &amp; prices <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
    @if($hasOffers)<a class="nav-link" href="{{ route('offers') }}">Offers <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>@endif
    <a class="nav-link" href="{{ route('gallery') }}">Gallery <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
    <a class="nav-link" href="{{ route('booking.manage') }}">My booking <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
    <a class="nav-link" href="{{ route('review.create') }}">Rate your visit <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
    <a class="nav-link" href="{{ route('home') }}#visit">Contact <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
    <a href="{{ route('booking') }}" class="btn btn-primary btn-block btn-lg">Book appointment</a>
</nav>

<main id="main">
    @yield('content')
</main>

@unless(View::hasSection('hide_footer'))
<footer class="site-footer">
    <div class="container">
        <div class="footer-grid">
            <div>
                <a class="brand brand-wordmark" href="{{ route('home') }}">
                    <span class="brand-name">{{ $salon }}</span>
                </a>
                @if(setting('salon_tagline'))
                    <p class="footer-about">{{ setting('salon_tagline') }}</p>
                @endif
                <div class="footer-social">
                    @if(setting('instagram_url'))
                        <a class="btn btn-icon btn-sm" href="{{ setting('instagram_url') }}" target="_blank" rel="noopener" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a>
                    @endif
                    @if(setting('facebook_url'))
                        <a class="btn btn-icon btn-sm" href="{{ setting('facebook_url') }}" target="_blank" rel="noopener" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
                    @endif
                    @if(whatsapp_url())
                        <a class="btn btn-icon btn-sm" href="{{ whatsapp_url() }}" target="_blank" rel="noopener" aria-label="WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>
                    @endif
                </div>
            </div>
            <div>
                <div class="footer-title">Explore</div>
                <ul class="footer-links">
                    <li><a href="{{ route('services') }}">Services &amp; prices</a></li>
                    @if($hasOffers)<li><a href="{{ route('offers') }}">Offers</a></li>@endif
                    <li><a href="{{ route('gallery') }}">Gallery</a></li>
                    <li><a href="{{ route('booking') }}">Book an appointment</a></li>
                    <li><a href="{{ route('booking.manage') }}">Manage my booking</a></li>
                    <li><a href="{{ route('review.create') }}">Rate your visit</a></li>
                </ul>
            </div>
            <div>
                <div class="footer-title">Team</div>
                <ul class="footer-links">
                    <li><a href="{{ route('stylist.login') }}" rel="nofollow">Stylist portal</a></li>
                    <li><a href="{{ route('admin.login') }}" rel="nofollow">Admin</a></li>
                </ul>
            </div>
            <div>
                <div class="footer-title">Contact</div>
                <ul class="footer-links">
                    @if(setting('salon_phone'))
                        <li><a href="tel:{{ preg_replace('/[^0-9+]/', '', setting('salon_phone')) }}"><i class="fa-solid fa-phone icon-muted" aria-hidden="true"></i>&nbsp; {{ setting('salon_phone') }}</a></li>
                    @endif
                    @if(setting('salon_email'))
                        <li><a href="mailto:{{ setting('salon_email') }}"><i class="fa-solid fa-envelope icon-muted" aria-hidden="true"></i>&nbsp; {{ setting('salon_email') }}</a></li>
                    @endif
                    @if(setting('salon_address'))
                        <li class="text-muted"><i class="fa-solid fa-location-dot icon-muted" aria-hidden="true"></i>&nbsp; {{ setting('salon_address') }}</li>
                    @endif
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <span>&copy; {{ date('Y') }} {{ $salon }}. All rights reserved.</span>
            <span>Online booking available 24/7</span>
        </div>
    </div>
</footer>
@endunless

@include('partials.toasts')
<script src="{{ asset_v('js/app.js') }}" defer></script>
@stack('scripts')
</body>
</html>
