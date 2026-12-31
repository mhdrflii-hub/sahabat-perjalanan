@extends('layouts.admin')

@section('title', 'Riwayat Driver')

@section('content')
    <div class="admin-content">
        <p class="eyebrow">RIWAYAT PENUGASAN</p>
        <h1>{{ $driver->name }}</h1>
        <p class="admin-intro">Data Driver dan penugasan yang tercatat pada booking.</p>
        <section class="admin-detail-card">
            <h2>Informasi Driver</h2>
            <p>WhatsApp <strong>{{ $driver->whatsapp }}</strong></p>
            <p>Nomor SIM <strong>{{ $driver->license_number ?: 'Belum diisi' }}</strong></p>
            <p>Status <strong>{{ $driver->availability_status === 'available' ? 'Tersedia' : 'Tidak tersedia' }}</strong></p>
            <p>Catatan admin <strong>{{ $driver->admin_notes ?: 'Tidak ada' }}</strong></p>
        </section>
        <section class="admin-dashboard-panel">
            <div class="admin-panel-heading"><div><h2>Riwayat booking</h2><p>Termasuk booking yang sudah selesai atau dibatalkan</p></div></div>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead><tr><th>Kode</th><th>Pelanggan</th><th>Kendaraan</th><th>Periode</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse ($bookings as $booking)
                            <tr>
                                <td data-label="Kode"><a class="text-link" href="{{ route('admin.bookings.show', $booking) }}">{{ $booking->reference }}</a></td>
                                <td data-label="Pelanggan">{{ $booking->customer_name }}</td>
                                <td data-label="Kendaraan">{{ $booking->car->name }}</td>
                                <td data-label="Periode">{{ $booking->pickup_date->format('d/m/Y') }} – {{ $booking->return_date->format('d/m/Y') }}</td>
                                <td data-label="Status">{{ $booking->effectiveStatus()->label() }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5">Belum ada riwayat penugasan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        {{ $bookings->links() }}
        <a class="text-link" href="{{ route('admin.drivers.index') }}">← Kembali ke Driver</a>
    </div>
@endsection
