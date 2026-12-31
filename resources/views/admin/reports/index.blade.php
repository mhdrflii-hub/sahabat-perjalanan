@extends('layouts.admin')

@section('title', 'Laporan')

@section('content')
    <div class="admin-content">
        <p class="eyebrow">ANALISIS OPERASIONAL</p>
        <h1>Laporan rental</h1>
        <p class="admin-intro">Ringkasan pendapatan, transaksi, booking, dan kendaraan populer dari data database.</p>

        <form method="get" action="{{ route('admin.reports.index') }}" class="admin-filters report-filters">
            <label>Periode
                <select name="period">
                    <option value="daily" @selected($filters['period'] === 'daily')>Harian</option>
                    <option value="monthly" @selected($filters['period'] === 'monthly')>Bulanan</option>
                    <option value="yearly" @selected($filters['period'] === 'yearly')>Tahunan</option>
                    <option value="custom" @selected($filters['period'] === 'custom')>Rentang tanggal</option>
                </select>
            </label>
            <label data-report-date-range>Dari <input name="from" type="date" value="{{ $filters['from'] ?? '' }}"></label>
            <label data-report-date-range>Sampai <input name="to" type="date" value="{{ $filters['to'] ?? '' }}"></label>
            <button class="button button-dark" type="submit">Terapkan</button>
            <a class="button button-outline-dark" href="{{ route('admin.reports.export', request()->query()) }}">Ekspor pembayaran terverifikasi</a>
        </form>

        <div class="dashboard-cards">
            <article><span>Total booking pada periode</span><strong>{{ number_format($bookingCount, 0, ',', '.') }}</strong><i class="metric-icon">BK</i></article>
            <article><span>Pembayaran terverifikasi</span><strong>{{ number_format($verifiedPaymentCount, 0, ',', '.') }}</strong><i class="metric-icon">BY</i></article>
            <article><span>Pendapatan terverifikasi</span><strong>Rp{{ number_format($verifiedRevenue, 0, ',', '.') }}</strong><i class="metric-icon">Rp</i></article>
        </div>
        <p class="data-note">Booking dikelompokkan berdasarkan tanggal dibuat; pendapatan dihitung berdasarkan tanggal verifikasi pembayaran.</p>

        <section class="admin-detail-card">
            <h2>Kendaraan paling sering disewa</h2>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead><tr><th>Peringkat</th><th>Kendaraan</th><th>Booking berhasil</th></tr></thead>
                    <tbody>
                        @forelse ($popularCars as $popularCar)
                            <tr><td data-label="Peringkat">{{ $loop->iteration }}</td><td data-label="Kendaraan">{{ $popularCar->car->name }}</td><td data-label="Booking berhasil">{{ number_format($popularCar->booking_count, 0, ',', '.') }}</td></tr>
                        @empty
                            <tr><td colspan="3">Belum ada booking terkonfirmasi pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="admin-dashboard-panel">
            <div class="admin-panel-heading"><div><h2>Booking</h2><p>Semua status booking yang dibuat pada periode terpilih</p></div></div>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead><tr><th>Tanggal dibuat</th><th>Kode</th><th>Kendaraan</th><th>Pelanggan</th><th>Total snapshot</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse ($bookings as $booking)
                            <tr>
                                <td data-label="Tanggal dibuat">{{ $booking->created_at->format('d/m/Y') }}</td>
                                <td data-label="Kode"><a class="text-link" href="{{ route('admin.bookings.show', $booking) }}">{{ $booking->reference }}</a></td>
                                <td data-label="Kendaraan">{{ $booking->car->name }}</td>
                                <td data-label="Pelanggan">{{ $booking->customer_name }}</td>
                                <td data-label="Total snapshot">Rp{{ number_format($booking->total_price, 0, ',', '.') }}</td>
                                <td data-label="Status">{{ $booking->effectiveStatus()->label() }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6">Belum ada data booking pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $bookings->links() }}
        </section>

        <section class="admin-dashboard-panel report-payment-panel">
            <div class="admin-panel-heading"><div><h2>Pembayaran terverifikasi</h2><p>Daftar transaksi berdasarkan tanggal verifikasi; selaras dengan ekspor CSV</p></div></div>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead><tr><th>Waktu verifikasi</th><th>Kode booking</th><th>Pelanggan</th><th>Metode</th><th>Nominal</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse ($payments as $payment)
                            <tr>
                                <td data-label="Waktu verifikasi">{{ $payment->verified_at?->format('d/m/Y H:i') ?? '-' }}</td>
                                <td data-label="Kode booking"><a class="text-link" href="{{ route('admin.bookings.show', $payment->booking) }}">{{ $payment->booking->reference }}</a></td>
                                <td data-label="Pelanggan">{{ $payment->booking->customer_name }}</td>
                                <td data-label="Metode">{{ $payment->proof_path ? 'Transfer manual' : 'Pembayaran di tempat' }}</td>
                                <td data-label="Nominal">Rp{{ number_format($payment->amount, 0, ',', '.') }}</td>
                                <td data-label="Status">{{ $payment->status->label() }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6">Belum ada pembayaran terverifikasi pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $payments->links() }}
        </section>
    </div>
@endsection
