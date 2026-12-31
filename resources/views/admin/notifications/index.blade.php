@extends('layouts.admin')

@section('title', 'Notifikasi')

@section('content')
    <div class="admin-content">
        <p class="eyebrow">PEMBARUAN OPERASIONAL</p>
        <h1>Riwayat notifikasi</h1>
        @if (session('status'))<p class="success-message">{{ session('status') }}</p>@endif
        <section
            class="admin-push-settings"
            data-push-settings
            data-public-key="{{ $pushPublicKey ?? '' }}"
            data-subscribe-url="{{ route('admin.notifications.push-subscriptions.store') }}"
            data-test-url="{{ route('admin.notifications.push-test') }}"
        >
            <div>
                <h2>Notifikasi browser</h2>
                @if ($pushConfigured)
                    <p>Aktifkan pemberitahuan booking di perangkat ini. Notifikasi hanya berisi informasi umum dan tidak menyertakan data pelanggan.</p>
                @else
                    <p>Belum aktif: kunci VAPID belum dikonfigurasi pada server.</p><p>Untuk mengaktifkan, isi variabel <code>VAPID_PUBLIC_KEY</code>, <code>VAPID_PRIVATE_KEY</code>, dan <code>VAPID_SUBJECT</code> (format <code>mailto:email@domain</code> atau URL situs) pada environment hosting/Railway, lalu redeploy. Pasangan kunci dibuat oleh pengelola server lewat library Web Push (<code>Minishlink\WebPush\VAPID::createVapidKeys()</code>, lihat PANDUAN_NOTIFIKASI.md); salin nilainya hanya ke environment hosting, jangan commit kunci privat ke repo. Setelah redeploy, muat ulang halaman ini lalu klik Aktifkan di perangkat ini.</p>
                @endif
                <p class="admin-push-status" data-push-status role="status" aria-live="polite"></p>
            </div>
            @if ($pushConfigured)
                <div class="admin-push-actions">
                    <button class="button button-outline-dark" type="button" data-push-enable>Aktifkan di perangkat ini</button>
                    <button class="button button-dark" type="button" data-push-test>Kirim notifikasi uji</button>
                </div>
            @endif
            @if ($pushSubscriptions->isNotEmpty())
                <ul class="admin-push-devices">
                    @foreach ($pushSubscriptions as $subscription)
                        <li>
                            <span>{{ $subscription->device_name ?: 'Perangkat' }} <small>Ditambahkan {{ $subscription->created_at->format('d/m/Y') }}</small></span>
                            <button
                                type="button"
                                class="text-link"
                                data-push-remove
                                data-delete-url="{{ route('admin.notifications.push-subscriptions.destroy', $subscription) }}"
                            >Hapus perangkat</button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
        <div class="admin-notification-controls"><label><input type="checkbox" data-notification-sound-toggle> Suara notifikasi</label><button type="button" data-notification-test-sound>Uji suara</button></div>         <form method="post" action="{{ route('admin.notifications.read-all') }}" class="admin-filters">
            @csrf
            <button class="button button-dark" type="submit">Tandai semua sudah dibaca</button>
        </form>
        <div class="admin-notification-history-list">
            @forelse ($notifications as $notification)
                @php
                    $bookingId = $notification->data['booking_id'] ?? null;
                    $notificationUrl = $bookingId === null
                        ? route('admin.notifications.index')
                        : route('admin.bookings.show', $bookingId);
                @endphp
                <article class="admin-notification-history-item {{ $notification->read_at ? '' : 'is-unread' }}">
                    <div>
                        <strong>{{ $notification->type === 'booking.created' ? 'Booking Baru Masuk!' : 'Pemberitahuan' }}</strong>
                        <p>{{ $notification->data['customer_name'] ?? 'Ada pembaruan operasional.' }}@if (! empty($notification->data['car_name'])) mengajukan booking {{ $notification->data['car_name'] }}.@endif</p>
                        <small>{{ $notification->created_at->format('d/m/Y H:i') }}</small>
                    </div>
                    <div class="admin-notification-history-actions">
                        @if ($bookingId !== null)<a class="text-link" href="{{ $notificationUrl }}">Lihat booking</a>@endif
                        @if (! $notification->read_at)
                            <form method="post" action="{{ route('admin.notifications.read', $notification->id) }}">
                                @csrf
                                <button class="text-link" type="submit">Tandai dibaca</button>
                            </form>
                        @endif
                    </div>
                </article>
            @empty
                <p class="empty-state">Belum ada notifikasi.</p>
            @endforelse
        </div>
        {{ $notifications->links() }}
    </div>
@endsection
