<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#101c2c">
    <meta name="robots" content="noindex,nofollow">
    <link rel="icon" type="image/png" href="{{ asset('images/sahabat-perjalanan.png') }}">
    <link rel="manifest" href="{{ asset('admin/manifest.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('admin/icons/apple-touch-icon.png') }}">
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
                <a class="{{ request()->routeIs('admin.calendar.*') ? 'is-active' : '' }}" href="{{ route('admin.calendar.index') }}"><span class="admin-nav-icon">03</span>Kalender armada</a>
                <a class="{{ request()->routeIs('admin.categories.*') ? 'is-active' : '' }}" href="{{ route('admin.categories.index') }}"><span class="admin-nav-icon">04</span>Kategori armada</a>
                <a class="{{ request()->routeIs('admin.bookings.*') ? 'is-active' : '' }}" href="{{ route('admin.bookings.index') }}"><span class="admin-nav-icon">05</span>Booking</a>
                <a class="{{ request()->routeIs('admin.customers.*') ? 'is-active' : '' }}" href="{{ route('admin.customers.index') }}"><span class="admin-nav-icon">06</span>Data Pelanggan</a>
                <a class="{{ request()->routeIs('admin.payments.*') ? 'is-active' : '' }}" href="{{ route('admin.payments.index') }}"><span class="admin-nav-icon">07</span>Pembayaran</a>
                <a class="{{ request()->routeIs('admin.drivers.*') ? 'is-active' : '' }}" href="{{ route('admin.drivers.index') }}"><span class="admin-nav-icon">08</span>Driver</a>
                <a class="{{ request()->routeIs('admin.reports.*') ? 'is-active' : '' }}" href="{{ route('admin.reports.index') }}"><span class="admin-nav-icon">09</span>Laporan</a>
                <a class="{{ request()->routeIs('admin.notifications.*') ? 'is-active' : '' }}" href="{{ route('admin.notifications.index') }}"><span class="admin-nav-icon">10</span>Notifikasi</a>
                <a class="{{ request()->routeIs('admin.settings.*') ? 'is-active' : '' }}" href="{{ route('admin.settings.index') }}"><span class="admin-nav-icon">11</span>Pengaturan</a>
                <a class="{{ request()->routeIs('admin.activity-logs.*') ? 'is-active' : '' }}" href="{{ route('admin.activity-logs.index') }}"><span class="admin-nav-icon">12</span>Aktivitas admin</a>
                <a class="{{ request()->routeIs('admin.faqs.*') ? 'is-active' : '' }}" href="{{ route('admin.faqs.index') }}"><span class="admin-nav-icon">13</span>FAQ website</a>
                <a class="{{ request()->routeIs('admin.requirements.*') ? 'is-active' : '' }}" href="{{ route('admin.requirements.index') }}"><span class="admin-nav-icon">14</span>Persyaratan sewa</a>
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
                    <button class="button button-outline-dark admin-pwa-install" type="button" data-pwa-install>Pasang Aplikasi</button>
                    <a class="admin-notification-mobile-link" href="{{ route('admin.notifications.index') }}" aria-label="Lihat riwayat notifikasi"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21a2 2 0 0 0 4 0"/></svg><span class="admin-notification-badge" data-unread-badge @if($unreadAdminNotificationCount === 0) hidden @endif>{{ $unreadAdminNotificationCount > 99 ? '99+' : $unreadAdminNotificationCount }}</span></a>             <details class="admin-notifications" data-admin-notifications data-poll-url="{{ route('admin.notifications.poll') }}" data-user-id="{{ auth()->id() }}">
                        <summary aria-label="Notifikasi booking">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" /></svg>
                            <span class="admin-notification-badge" data-unread-badge @if ($unreadAdminNotificationCount === 0) hidden @endif>{{ $unreadAdminNotificationCount }}</span>
                        </summary>
                        <div class="admin-notification-menu">
                            <div class="admin-notification-heading"><strong>Notifikasi terbaru</strong>
                                <form method="post" action="{{ route('admin.notifications.read-all') }}">@csrf<button type="submit">Tandai semua dibaca</button></form>
                            </div>
                            <div class="admin-notification-list" data-notification-list>
                                @forelse ($adminNotifications as $notification)
                                    @php
                                        $notificationUrl = isset($notification->data['booking_id'])
                                            ? route('admin.bookings.show', $notification->data['booking_id'])
                                            : route('admin.notifications.index');
                                    @endphp
                                    <a class="admin-notification-item {{ $notification->read_at ? '' : 'is-unread' }}" data-notification-id="{{ $notification->id }}" href="{{ $notificationUrl }}">
                                        <strong>{{ $notification->type === 'booking.created' ? 'Booking Baru Masuk!' : 'Pemberitahuan' }}</strong>
                                        <span>{{ $notification->data['customer_name'] ?? 'Ada pembaruan operasional.' }}@if (! empty($notification->data['car_name'])) mengajukan booking {{ $notification->data['car_name'] }}.@endif</span>
                                        <small>{{ $notification->created_at->diffForHumans() }}</small>
                                    </a>
                                @empty
                                    <p class="admin-notification-empty">Belum ada notifikasi baru.</p>
                                @endforelse
                            </div>
                            <div class="admin-notification-controls">
                                <label><input type="checkbox" data-notification-sound-toggle> Suara notifikasi</label>
                                <button type="button" data-notification-test-sound>Uji suara</button>
                            </div>
                            <a class="admin-notification-history" href="{{ route('admin.notifications.index') }}">Lihat riwayat notifikasi</a>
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
    <div class="admin-booking-toast" data-notification-toast role="status" aria-live="polite" hidden>
        <div><strong>Booking Baru Masuk!</strong><p data-notification-toast-message></p></div>
        <div class="admin-booking-toast-actions"><a class="button button-gold" data-notification-toast-link href="{{ route('admin.bookings.index') }}">Lihat Detail</a><button type="button" data-notification-toast-close aria-label="Tutup notifikasi">Tutup</button></div>
    </div>
    <dialog class="admin-pwa-dialog" data-pwa-dialog aria-labelledby="pwa-dialog-title">
        <h2 id="pwa-dialog-title">Sahabat Perjalanan Admin</h2>
        <p>Di Android atau desktop, pilih “Pasang aplikasi” dari menu browser. Di iPhone, buka menu Bagikan di Safari lalu pilih “Tambahkan ke Layar Utama”.</p>
        <p>Aplikasi memerlukan koneksi internet untuk mengelola booking. Data pelanggan tidak disimpan saat offline.</p>
        <button class="button button-dark" type="button" data-pwa-close>Tutup</button>
    </dialog>
</body>
</html>
