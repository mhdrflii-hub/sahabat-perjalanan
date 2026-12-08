<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Dashboard Admin') | Sahabat Perjalanan</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="admin-body">
    <div class="admin-shell">
        <aside class="admin-sidebar">
            <div class="admin-brand-row">
                <a class="brand brand-footer admin-brand" href="{{ route('admin.dashboard') }}">
                    <img src="{{ asset('images/sahabat-perjalanan.png') }}" alt="Logo Sahabat Perjalanan" class="brand-logo">
                    <span><strong>SAHABAT</strong><small>PERJALANAN · ADMIN</small></span>
                </a>
                <button class="admin-menu-toggle" type="button" aria-controls="admin-navigation" aria-expanded="false" aria-label="Buka navigasi" data-admin-menu-toggle>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16" /></svg>
                </button>
            </div>
            <nav id="admin-navigation" aria-label="Navigasi dashboard">
                <a class="{{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}" href="{{ route('admin.dashboard') }}"><span class="admin-nav-icon">01</span>Ringkasan</a>
                <a class="{{ request()->routeIs('admin.cars.*', 'admin.pricing.*') ? 'is-active' : '' }}" href="{{ route('admin.cars.index') }}"><span class="admin-nav-icon">02</span>Armada &amp; harga</a>
                <a class="{{ request()->routeIs('admin.categories.*') ? 'is-active' : '' }}" href="{{ route('admin.categories.index') }}"><span class="admin-nav-icon">03</span>Kategori armada</a>
                <a class="{{ request()->routeIs('admin.bookings.*') ? 'is-active' : '' }}" href="{{ route('admin.bookings.index') }}"><span class="admin-nav-icon">04</span>Booking</a>
                <a class="{{ request()->routeIs('admin.customers.*') ? 'is-active' : '' }}" href="{{ route('admin.customers.index') }}"><span class="admin-nav-icon">05</span>Pelanggan</a>
                <a class="{{ request()->routeIs('admin.payments.*') ? 'is-active' : '' }}" href="{{ route('admin.payments.index') }}"><span class="admin-nav-icon">06</span>Pembayaran</a>
                <a class="{{ request()->routeIs('admin.drivers.*') ? 'is-active' : '' }}" href="{{ route('admin.drivers.index') }}"><span class="admin-nav-icon">07</span>Sopir</a>
                <a class="{{ request()->routeIs('admin.reports.*') ? 'is-active' : '' }}" href="{{ route('admin.reports.index') }}"><span class="admin-nav-icon">08</span>Laporan</a>
                <a class="{{ request()->routeIs('admin.settings.*') ? 'is-active' : '' }}" href="{{ route('admin.settings.index') }}"><span class="admin-nav-icon">09</span>Pengaturan</a>
                <a class="{{ request()->routeIs('admin.activity-logs.*') ? 'is-active' : '' }}" href="{{ route('admin.activity-logs.index') }}"><span class="admin-nav-icon">10</span>Aktivitas admin</a>
                <a href="{{ route('home') }}"><span class="admin-nav-icon">↗</span>Lihat website</a>
            </nav>
            <div class="admin-sidebar-footer"><span>WORKSPACE</span><strong>Operasional Rental</strong></div>
        </aside>
        <main class="admin-main">
            <header class="admin-topbar">
                <div class="admin-topbar-left">
                    <nav class="admin-breadcrumb" aria-label="Breadcrumb"><a href="{{ route('admin.dashboard') }}">Dashboard</a><span>/</span><span>@yield('title', 'Ringkasan')</span></nav>
                    <form class="admin-search" method="get" action="{{ route('admin.bookings.index') }}" role="search">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8" /><path d="m16 16 4.5 4.5" /></svg>
                        <input type="search" name="search" value="{{ request()->routeIs('admin.bookings.*') ? request('search') : '' }}" placeholder="Cari booking atau pelanggan" aria-label="Cari booking atau pelanggan">
                        <button type="submit">Cari</button>
                    </form>
                </div>
                <div class="admin-topbar-actions">
                    <details class="admin-notifications">
                        <summary aria-label="Notifikasi operasional">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" /></svg>
                            @if (($adminNotificationCounts['bookings'] + $adminNotificationCounts['payments']) > 0)<span class="admin-notification-dot"></span>@endif
                        </summary>
                        <div class="admin-notification-menu">
                            <strong>Perlu ditindaklanjuti</strong>
                            <a href="{{ route('admin.bookings.index', ['status' => 'pending_review']) }}">Booking menunggu <b>{{ $adminNotificationCounts['bookings'] }}</b></a>
                            <a href="{{ route('admin.payments.index') }}">Pembayaran menunggu <b>{{ $adminNotificationCounts['payments'] }}</b></a>
                        </div>
                    </details>
                    <details class="admin-profile">
                        <summary>
                            <span class="admin-avatar">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                            <span class="admin-profile-copy"><strong>{{ auth()->user()->name }}</strong><small>Administrator</small></span>
                            <svg class="admin-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m7 10 5 5 5-5" /></svg>
                        </summary>
                        <div class="admin-profile-menu">
                            <strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->email }}</small>
                            <form method="post" action="{{ route('admin.logout') }}">@csrf<button type="submit">Keluar dari dashboard</button></form>
                        </div>
                    </details>
                </div>
            </header>
            <div class="admin-page-content">@yield('content')</div>
        </main>
    </div>
</body>
</html>
