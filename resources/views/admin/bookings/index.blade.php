@extends('layouts.admin')

@section('title', 'Manajemen Booking')

@section('content')
    <div class="admin-content">
        <p class="eyebrow">OPERASIONAL</p><h1>Manajemen booking</h1>
        <form class="admin-filters" method="get" action="{{ route('admin.bookings.index') }}">
            <input name="search" value="{{ request('search') }}" placeholder="Cari kode, nama, atau WhatsApp" aria-label="Cari booking">
            <select name="status" aria-label="Filter status">
                <option value="">Semua status</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
            <button class="button button-dark" type="submit">Filter</button>
            <a class="button button-outline-dark" href="{{ route('admin.bookings.export', request()->query()) }}">⬇ Unduh CSV Booking</a>
        </form>
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Kode</th><th>Pelanggan</th><th>Kontak</th><th>Kendaraan</th><th>Tanggal</th><th>Total</th><th>Status</th></tr></thead><tbody>
            @forelse ($bookings as $booking)
                <tr><td data-label="Kode"><a class="text-link" href="{{ route('admin.bookings.show', $booking) }}">{{ $booking->reference }}</a></td><td data-label="Pelanggan">{{ $booking->customer_name }}</td><td data-label="Kontak"><a class="text-link" href="https://wa.me/{{ \App\Models\Customer::normalizeWhatsapp($booking->customer_whatsapp) }}" target="_blank" rel="noopener">{{ $booking->customer_whatsapp }}</a></td><td data-label="Kendaraan">{{ $booking->car->name }}</td><td data-label="Tanggal">{{ $booking->pickup_date->format('d/m/Y') }} - {{ $booking->return_date->format('d/m/Y') }}</td><td data-label="Total">Rp{{ number_format($booking->total_price, 0, ',', '.') }}</td><td data-label="Status">{{ $booking->effectiveStatus()->label() }}</td></tr>
            @empty
                <tr><td colspan="7">Booking tidak ditemukan.</td></tr>
            @endforelse
        </tbody></table></div>
        {{ $bookings->links() }}
    </div>
@endsection
