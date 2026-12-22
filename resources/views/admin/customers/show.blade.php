@extends('layouts.admin')

@section('title', 'Detail pelanggan')

@section('content')
    <div class="admin-content">
        <p class="eyebrow">RIWAYAT PELANGGAN</p>
        <h1>{{ $customer->customer_name }}</h1>
        <p class="admin-intro">Data yang tersedia berasal dari pengajuan booking pelanggan.</p>
        <section class="admin-detail-card">
            <h2>Informasi kontak</h2>
            <p>WhatsApp <strong>{{ $customer->customer_whatsapp }}</strong></p>
            <p>Email <strong>{{ $customer->customer_email ?: 'Tidak diberikan' }}</strong></p>
            <p>Catatan terakhir <strong>{{ $customer->customer_notes ?: 'Tidak ada' }}</strong></p>
        </section>
        <section class="admin-dashboard-panel">
            <div class="admin-panel-heading"><div><h2>Riwayat booking</h2><p>Semua booking dengan nomor WhatsApp ini</p></div></div>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead><tr><th>Kode</th><th>Kendaraan</th><th>Periode</th><th>Layanan</th><th>Driver</th><th>Total</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse ($bookings as $booking)
                            <tr>
                                <td><a class="text-link" href="{{ route('admin.bookings.show', $booking) }}">{{ $booking->reference }}</a></td>
                                <td>{{ $booking->car->name }}</td>
                                <td>{{ $booking->pickup_date->format('d/m/Y') }} – {{ $booking->return_date->format('d/m/Y') }}</td>
                                <td>{{ $booking->service_type === 'self_drive' ? 'Lepas kunci' : 'Dengan Driver' }}</td>
                                <td>{{ $booking->driver?->name ?: '—' }}</td>
                                <td>Rp{{ number_format($booking->total_price, 0, ',', '.') }}</td>
                                <td>{{ $booking->status->label() }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7">Belum ada riwayat booking.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        {{ $bookings->links() }}
        <a class="text-link" href="{{ route('admin.customers.index') }}">← Kembali ke pelanggan</a>
    </div>
@endsection
