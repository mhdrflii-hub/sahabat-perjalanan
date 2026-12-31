@extends('layouts.admin')

@section('title', 'Ringkasan')

@section('content')
    <div class="admin-content">
        <p class="eyebrow">OVERVIEW OPERASIONAL</p>
        <h1>Selamat datang, {{ auth()->user()->name }}</h1>
        <p class="admin-intro">Pantau armada, booking, dan pembayaran Sahabat Perjalanan dari satu tempat. Angka armada mewakili jenis kendaraan di katalog, bukan jumlah unit fisik.</p>
        <section class="admin-download-panel" aria-label="Unduh data dan pasang aplikasi admin">
            <div>
                <h2>Unduh data admin</h2>
                <p>Simpan salinan CSV untuk dibuka di Excel/Google Sheets. File berisi data pelanggan, jadi simpan di tempat aman.</p>
            </div>
            <div class="admin-download-actions">
                <a class="button button-dark" href="{{ route('admin.bookings.export') }}">⬇ Unduh CSV Booking</a>
                <a class="button button-outline-dark" href="{{ route('admin.customers.export') }}">⬇ Unduh CSV Pelanggan</a>
                <a class="button button-outline-dark" href="{{ route('admin.reports.export') }}">⬇ Unduh CSV Laporan</a>
                <button class="button button-gold" type="button" data-pwa-install>Pasang Aplikasi Admin</button>
            </div>
            <p class="admin-download-note">Pasang Aplikasi Admin membuat ikon SP Admin di layar HP. Di iPhone: buka Safari → Bagikan → Tambahkan ke Layar Utama.</p>
        </section>

        <div class="dashboard-cards">
            <article><span>Jenis kendaraan terdaftar</span><strong>{{ number_format($vehicleTypeCount, 0, ',', '.') }}</strong><i class="metric-icon">AR</i></article>
            <article><span>Jenis aktif di katalog</span><strong>{{ number_format($activeVehicleTypeCount, 0, ',', '.') }}</strong><i class="metric-icon">AV</i></article>
            <article><span>Booking berlangsung hari ini</span><strong>{{ number_format($ongoingBookingCount, 0, ',', '.') }}</strong><i class="metric-icon">SE</i></article>
            <article><span>Booking menunggu konfirmasi</span><strong>{{ number_format($pendingBookingCount, 0, ',', '.') }}</strong><i class="metric-icon">BK</i></article>
            <article><span>Booking aktif</span><strong>{{ number_format($activeBookingCount, 0, ',', '.') }}</strong><i class="metric-icon">AK</i></article>
            <article><span>Pendapatan terverifikasi</span><strong>Rp{{ number_format($verifiedRevenue, 0, ',', '.') }}</strong><i class="metric-icon">Rp</i></article>
            <article><span>Pembayaran menunggu verifikasi</span><strong>{{ number_format($pendingPaymentCount, 0, ',', '.') }}</strong><i class="metric-icon">BY</i></article>
        </div>

        <div class="admin-dashboard-charts">
            <section class="admin-chart-card" aria-labelledby="revenue-chart-title">
                <div class="admin-chart-heading">
                    <div><h2 id="revenue-chart-title">Pendapatan terverifikasi</h2><p>Enam bulan terakhir · pembayaran yang sudah diverifikasi</p></div>
                    <span class="admin-chart-total">Rp{{ number_format($revenueTotalInPeriod, 0, ',', '.') }}</span>
                </div>
                @if ($revenueHasData)
                    <div class="admin-chart-bars" role="img" aria-label="Grafik pendapatan terverifikasi per bulan">
                        @foreach ($revenueSeries as $point)
                            <div class="admin-chart-column" title="{{ $point['label'] }}: Rp{{ number_format($point['value'], 0, ',', '.') }}">
                                <strong>Rp{{ number_format($point['value'], 0, ',', '.') }}</strong>
                                <div class="admin-chart-track"><span class="admin-chart-bar" style="height: {{ $point['height'] }}%"></span></div>
                                <small>{{ $point['label'] }}</small>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="admin-chart-empty" role="status">Belum ada pendapatan terverifikasi dalam enam bulan terakhir.</p>
                @endif
            </section>
            <section class="admin-chart-card" aria-labelledby="booking-chart-title">
                <div class="admin-chart-heading">
                    <div><h2 id="booking-chart-title">Tren booking</h2><p>Semua booking masuk dalam enam bulan terakhir</p></div>
                    <span class="admin-chart-total">{{ number_format($bookingCountInPeriod, 0, ',', '.') }} booking</span>
                </div>
                @if ($bookingHasData)
                    <div class="admin-chart-bars" role="img" aria-label="Grafik jumlah booking per bulan">
                        @foreach ($bookingSeries as $point)
                            <div class="admin-chart-column" title="{{ $point['label'] }}: {{ $point['value'] }} booking">
                                <strong>{{ number_format($point['value'], 0, ',', '.') }}</strong>
                                <div class="admin-chart-track"><span class="admin-chart-bar" style="height: {{ $point['height'] }}%"></span></div>
                                <small>{{ $point['label'] }}</small>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="admin-chart-empty" role="status">Belum ada booking dalam enam bulan terakhir.</p>
                @endif
            </section>
        </div>

        <div class="admin-dashboard-lower">
            <section class="admin-dashboard-panel">
                <div class="admin-panel-heading">
                    <div><h2>Booking terbaru</h2><p>Permintaan sewa yang terakhir masuk</p></div>
                    <a class="text-link" href="{{ route('admin.bookings.index') }}">Lihat semua</a>
                </div>
                <div class="admin-table-wrap admin-dashboard-booking-table">
                    <table class="admin-table">
                        <thead><tr><th>Kode booking</th><th>Pelanggan</th><th>Kendaraan</th><th>Periode</th><th>Status</th></tr></thead>
                        <tbody>
                            @forelse ($recentBookings as $booking)
                                <tr>
                                    <td data-label="Kode booking"><a class="text-link" href="{{ route('admin.bookings.show', $booking) }}">{{ $booking->reference }}</a></td>
                                    <td data-label="Pelanggan">{{ $booking->customer_name }}</td>
                                    <td data-label="Kendaraan">{{ $booking->car->name }}</td>
                                    <td data-label="Periode">{{ $booking->pickup_date->format('d/m/Y') }} – {{ $booking->return_date->format('d/m/Y') }}</td>
                                    <td data-label="Status">{{ $booking->effectiveStatus()->label() }}</td>
                                </tr>
                            @empty
                                <tr class="empty-row"><td colspan="5">Belum ada data booking.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="admin-dashboard-panel">
                <div class="admin-panel-heading">
                    <div><h2>Aktivitas admin</h2><p>Perubahan terbaru di dashboard</p></div>
                    <a class="text-link" href="{{ route('admin.activity-logs.index') }}">Riwayat</a>
                </div>
                <div class="admin-activity-list">
                    @forelse ($recentActivities as $activity)
                        <article class="admin-activity-item">
                            <span class="admin-activity-mark">{{ strtoupper(substr($activity->event, 0, 2)) }}</span>
                            <div><strong>{{ $activity->description }}</strong><small>{{ $activity->user?->name ?? 'Sistem' }} · {{ $activity->created_at->format('d/m/Y H:i') }}</small></div>
                        </article>
                    @empty
                        <p class="empty-state">Belum ada aktivitas admin yang tercatat.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
@endsection
