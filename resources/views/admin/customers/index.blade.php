@extends('layouts.admin')
@section('title', 'Data Pelanggan')
@section('content')
<div class="admin-page-heading">
    <h1>Data Pelanggan</h1>
    <div class="admin-heading-actions">
        <a class="button button-outline-dark" href="{{ route('admin.customers.export', request()->query()) }}">⬇ Unduh CSV Pelanggan</a>
        <a class="button button-gold" href="{{ route('admin.customers.create') }}">+ Tambah Pelanggan Manual</a>
    </div>
</div>
@if(session('status'))<p class="success-message">{{ session('status') }}</p>@endif
@if(($duplicateWhatsapp ?? collect())->isNotEmpty())
    <p class="form-error" role="alert">Peringatan: ada nomor WhatsApp pelanggan yang duplikat ({{ $duplicateWhatsapp->implode(', ') }}). Gabungkan/hapus duplikatnya, lalu pengelola menjalankan perintah customers:ensure-whatsapp-unique agar pengaman unik nomor terpasang penuh.</p>
@endif
<form method="GET" action="{{ route('admin.customers.index') }}" class="admin-inline-search">
    <input type="search" name="q" value="{{ $search }}" placeholder="Cari nama atau nomor WhatsApp" aria-label="Cari nama atau nomor WhatsApp">
    <button class="button button-dark" type="submit">Cari</button>
</form>
<div class="admin-table-wrap">
    <table class="admin-table">
        <thead><tr><th>Nama</th><th>WhatsApp</th><th>Email</th><th>Booking</th><th>Dokumen</th><th>Tindakan</th></tr></thead>
        <tbody>
        @forelse($customers as $customer)
            <tr>
                <td data-label="Nama">{{ $customer->name }}</td>
                <td data-label="WhatsApp">@if ($customer->whatsapp)<a class="text-link" href="https://wa.me/{{ \App\Models\Customer::normalizeWhatsapp($customer->whatsapp) }}" target="_blank" rel="noopener">{{ $customer->whatsapp }}</a>@else<span>Belum diisi</span>@endif</td>
                <td data-label="Email">{{ $customer->email ?? '-' }}</td>
                <td data-label="Booking">{{ $customer->bookings_count }}</td>
                <td data-label="Dokumen">
                    <span class="admin-document-summary">
                        @foreach(['KTP', 'SIM', 'KK'] as $documentType)
                            @php $hasDocument = $customer->documents->contains('document_type', $documentType); @endphp
                            <span class="admin-document-chip{{ $hasDocument ? ' is-uploaded' : '' }}">{{ $documentType }} {{ $hasDocument ? '✓' : '–' }}</span>
                        @endforeach
                    </span>
                </td>
                <td data-label="Tindakan"><div class="admin-row-actions">
                    <a href="{{ route('admin.customers.show', $customer) }}">Detail</a>
                    <a href="{{ route('admin.customers.edit', $customer) }}">Edit</a>
                    <a href="{{ route('admin.customers.edit', $customer) }}#dokumen">Dokumen KTP/SIM/KK</a>
                    <form method="POST" action="{{ route('admin.customers.destroy', $customer) }}" onsubmit="return confirm(@js('Hapus pelanggan ' . $customer->name . '? Dokumen privatnya ikut dihapus permanen. Booking terkait tetap tersimpan tanpa tautan pelanggan.'))">@csrf @method('DELETE')<button type="submit">Hapus</button></form>
                </div></td>
            </tr>
        @empty
            <tr><td colspan="6">Belum ada data pelanggan manual.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
{{ $customers->links() }}
@if($derivedCustomers->total() > 0)
    <h2 class="admin-section-title">Pelanggan dari Booking (belum tersimpan)</h2>
    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead><tr><th>Nama</th><th>WhatsApp</th><th>Booking</th><th>Tindakan</th></tr></thead>
            <tbody>
            @foreach($derivedCustomers as $derived)
                <tr>
                    <td data-label="Nama">{{ $derived->customer_name }}</td>
                    <td data-label="WhatsApp"><a class="text-link" href="https://wa.me/{{ \App\Models\Customer::normalizeWhatsapp($derived->customer_whatsapp) }}" target="_blank" rel="noopener">{{ $derived->customer_whatsapp }}</a></td>
                    <td data-label="Booking">{{ $derived->bookings_count }}</td>
                    <td data-label="Tindakan"><div class="admin-row-actions">
                        <a href="{{ route('admin.customers.create', ['booking_id' => $derived->id]) }}">Simpan sebagai Data Pelanggan</a>
                        <form method="POST" action="{{ route('admin.customers.derived.dismiss') }}" onsubmit="return confirm(@js('Sembunyikan ' . $derived->customer_name . ' dari daftar ini? Riwayat booking tetap tersimpan dan namanya muncul lagi bila ada booking baru.'))">@csrf<input type="hidden" name="booking_id" value="{{ $derived->id }}"><button type="submit">Hapus dari daftar</button></form>
                    </div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $derivedCustomers->links() }}
@endif
@endsection
