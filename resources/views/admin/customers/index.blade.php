@extends('layouts.admin')

@section('title', 'Pelanggan')

@section('content')
    <div class="admin-content">
        <p class="eyebrow">DATA PELANGGAN</p>
        <h1>Daftar pelanggan</h1>
        <p class="admin-intro">Pelanggan dikelompokkan berdasarkan nomor WhatsApp dari data booking yang sudah masuk.</p>
        <form class="admin-filters" method="get" action="{{ route('admin.customers.index') }}" role="search">
            <input name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Cari nama, WhatsApp, atau email" aria-label="Cari pelanggan">
            <button class="button button-dark" type="submit">Cari pelanggan</button>
        </form>
        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th>Nama terbaru</th><th>WhatsApp</th><th>Email</th><th>Total booking</th><th>Booking terakhir</th><th></th></tr></thead>
                <tbody>
                    @forelse ($customers as $customer)
                        <tr>
                            <td>{{ $customer->customer_name }}</td>
                            <td>{{ $customer->customer_whatsapp }}</td>
                            <td>{{ $customer->customer_email ?: 'Tidak diberikan' }}</td>
                            <td>{{ number_format($customer->customer_booking_count, 0, ',', '.') }}</td>
                            <td>{{ $customer->created_at->format('d/m/Y') }}</td>
                            <td><a class="text-link" href="{{ route('admin.customers.show', ['booking' => $customer->reference]) }}">Detail riwayat</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6">Belum ada data pelanggan yang cocok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $customers->links() }}
    </div>
@endsection
