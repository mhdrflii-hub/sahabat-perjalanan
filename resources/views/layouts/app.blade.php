<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#08172b">
    <title>@yield('title', 'Sahabat Perjalanan') | Sahabat Perjalanan</title>
    <meta name="description" content="@yield('description', 'Rental mobil Sahabat Perjalanan, Depok. Teman Perjalanan untuk Setiap Tujuan.')">
    <meta name="robots" content="@yield('robots', 'index,follow')">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Sahabat Perjalanan">
    <meta property="og:title" content="@yield('title', 'Sahabat Perjalanan') | Sahabat Perjalanan">
    <meta property="og:description" content="@yield('description', 'Rental mobil Sahabat Perjalanan, Depok. Teman Perjalanan untuk Setiap Tujuan.')">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ asset('images/sahabat-perjalanan.png') }}">
    <meta name="twitter:card" content="summary">
    <link rel="icon" type="image/png" href="{{ asset('images/sahabat-perjalanan.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/sahabat-perjalanan.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="public-site">
    @include('components.public-icon-sprite')

    <header class="site-header">
        <div class="container nav-wrap">
            <a class="brand" href="{{ route('home') }}" aria-label="Sahabat Perjalanan, Beranda">
                <img src="{{ asset('images/sahabat-perjalanan.png') }}" alt="" class="brand-logo">
                <span><strong>SAHABAT</strong><small>PERJALANAN</small></span>
            </a>

            <nav class="main-nav" aria-label="Navigasi utama">
                <a href="{{ route('vehicles.index') }}" @if (request()->routeIs('vehicles.*')) aria-current="page" @endif>Armada</a>
                <a href="{{ route('services') }}" @if (request()->routeIs('services')) aria-current="page" @endif>Layanan</a>
                <a href="{{ route('about') }}" @if (request()->routeIs('about')) aria-current="page" @endif>Tentang Kami</a>
                <a href="{{ route('terms') }}" @if (request()->routeIs('terms')) aria-current="page" @endif>Syarat &amp; Ketentuan</a>
                <a href="{{ route('contact') }}" @if (request()->routeIs('contact')) aria-current="page" @endif>Kontak</a>
            <a href="{{ route('booking.track') }}" @if (request()->routeIs('booking.track*')) aria-current="page" @endif>Lacak Booking</a>
            </nav>

            <div class="nav-actions">
                <a class="nav-whatsapp" href="{{ $businessWhatsappUrl ?? 'https://wa.me/6289680620385' }}?text={{ rawurlencode('Halo Sahabat Perjalanan, saya ingin bertanya tentang rental mobil.') }}" target="_blank" rel="noopener" aria-label="Chat Sahabat Perjalanan via WhatsApp">
                    <svg class="icon" aria-hidden="true"><use href="#icon-whatsapp"></use></svg>
                </a>
                <a class="button button-gold nav-cta" href="{{ $businessWhatsappUrl ?? 'https://wa.me/6289680620385' }}?text={{ rawurlencode('Halo Sahabat Perjalanan, saya ingin berkonsultasi tentang rental mobil.') }}" target="_blank" rel="noopener">
                    Hubungi Admin
                    <svg class="icon icon-small" aria-hidden="true"><use href="#icon-arrow"></use></svg>
                </a>
            </div>

            <details class="mobile-menu" data-mobile-menu>
                <summary aria-label="Buka menu navigasi">
                    <span class="mobile-menu-label">Menu</span>
                    <span class="mobile-menu-icon" aria-hidden="true"><i></i><i></i><i></i></span>
                </summary>
                <button class="mobile-menu-backdrop" type="button" aria-label="Tutup menu navigasi" tabindex="-1"></button>
                <div class="mobile-menu-panel">
                    <nav aria-label="Navigasi seluler">
                        <a href="{{ route('home') }}">Beranda</a>
                        <a href="{{ route('vehicles.index') }}">Armada</a>
                        <a href="{{ route('services') }}">Layanan</a>
                        <a href="{{ route('about') }}">Tentang Kami</a>
                        <a href="{{ route('terms') }}">Syarat &amp; Ketentuan</a>
                        <a href="{{ route('contact') }}">Kontak</a>
                        <a href="{{ route('booking.track') }}">Lacak Booking</a>
                    </nav>
                    <a class="button button-gold mobile-menu-booking" href="{{ route('vehicles.index') }}">
                        Mulai Booking
                        <svg class="icon icon-small" aria-hidden="true"><use href="#icon-arrow"></use></svg>
                    </a>
                    <a class="mobile-menu-whatsapp" href="{{ $businessWhatsappUrl ?? 'https://wa.me/6289680620385' }}?text={{ rawurlencode('Halo Sahabat Perjalanan, saya ingin bertanya tentang rental mobil.') }}" target="_blank" rel="noopener">
                        <svg class="icon" aria-hidden="true"><use href="#icon-whatsapp"></use></svg>
                        Chat via WhatsApp
                    </a>
                </div>
            </details>
        </div>
    </header>

    <main>
        @yield('content')
    </main>

    <footer class="site-footer">
        <div class="container footer-grid">
            <div class="footer-brand-column">
                <a class="brand brand-footer" href="{{ route('home') }}">
                    <img src="{{ asset('images/sahabat-perjalanan.png') }}" alt="" class="brand-logo">
                    <span><strong>SAHABAT</strong><small>PERJALANAN</small></span>
                </a>
                <p>Teman Perjalanan untuk Setiap Tujuan.</p>
                @if (($businessSettings['business_address'] ?? config('business.address')) !== '')
                    <p class="footer-location"><svg class="icon icon-small" aria-hidden="true"><use href="#icon-location"></use></svg> {{ $businessSettings['business_address'] ?? config('business.address') }}</p>
                @endif
            </div>
            <div>
                <h2>Jelajahi</h2>
                <p><a href="{{ route('vehicles.index') }}">Armada</a></p>
                <p><a href="{{ route('services') }}">Layanan</a></p>
                <p><a href="{{ route('about') }}">Tentang Kami</a></p>
                <p><a href="{{ route('terms') }}">Syarat &amp; Ketentuan</a></p>
                <p>
                <a href="{{ route('booking.track') }}">Lacak Booking</a></p>
                
            </div>
            <div>
                <h2>Hubungi Kami</h2>
                <p><a href="{{ $businessWhatsappUrl ?? 'https://wa.me/6289680620385' }}" target="_blank" rel="noopener">WhatsApp {{ $businessSettings['whatsapp'] ?? config('business.whatsapp') }}</a></p>
                @if (! empty($businessSettings['business_email']))
                    <p><a href="mailto:{{ $businessSettings['business_email'] }}">{{ $businessSettings['business_email'] }}</a></p>
                @endif
                @if (! empty($businessSettings['business_hours']))
                    <p>Jam operasional: {{ $businessSettings['business_hours'] }}</p>
                @endif
            </div>
        </div>
        <div class="container footer-bottom"><span>© {{ now()->year }} Sahabat Perjalanan</span> <nav aria-label="Tautan footer"><a href="{{ route('contact') }}">Kontak</a> · <a href="{{ route('privacy') }}">Kebijakan Privasi</a></nav></div>
    </footer>
    <a class="floating-whatsapp" href="{{ $businessWhatsappUrl ?? 'https://wa.me/6289680620385' }}?text={{ rawurlencode('Halo Sahabat Perjalanan, saya ingin bertanya tentang rental mobil.') }}" target="_blank" rel="noopener" aria-label="Chat Admin melalui WhatsApp">
        <svg class="icon" aria-hidden="true"><use href="#icon-whatsapp"></use></svg>
        <span>Chat Admin</span>
    </a>
</body>
</html>
