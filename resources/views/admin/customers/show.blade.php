@extends('layouts.admin')
@section('title', 'Detail Data Pelanggan')
@section('content')
<h1>{{ $customer->name }}</h1>
@if(session('status'))<p class="success-message">{{ session('status') }}</p>@endif
@if($errors->any())<div class="form-error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<dl class="admin-detail-list">
    <div><dt>Nomor WhatsApp</dt><dd>@if ($customer->whatsapp)<a href="https://wa.me/{{ \App\Models\Customer::normalizeWhatsapp($customer->whatsapp) }}" target="_blank" rel="noopener">{{ $customer->whatsapp }}</a>@else Belum diisi @endif</dd></div>
    <div><dt>Email</dt><dd>{{ $customer->email ?? '-' }}</dd></div>
    <div><dt>Alamat</dt><dd>{{ $customer->address ?? '-' }}</dd></div>
    <div><dt>Catatan admin</dt><dd>{{ $customer->admin_notes ?? '-' }}</dd></div>
    <div><dt>Instagram</dt><dd>@if($customer->instagram)<a href="https://instagram.com/{{ $customer->instagram }}" target="_blank" rel="noopener">{{ '@'.$customer->instagram }}</a>@else - @endif</dd></div>
    <div><dt>TikTok</dt><dd>@if($customer->tiktok)<a href="https://tiktok.com/@{{ $customer->tiktok }}" target="_blank" rel="noopener">{{ '@'.$customer->tiktok }}</a>@else - @endif</dd></div>
    <div><dt>Kontak darurat</dt><dd>{{ $customer->emergency_contact_name ?? '-' }}@if($customer->emergency_contact_relation) ({{ $customer->emergency_contact_relation }})@endif</dd></div>
    <div><dt>Nomor kontak darurat</dt><dd>@if($customer->emergency_contact_phone)<a href="https://wa.me/{{ \App\Models\Customer::normalizeWhatsapp($customer->emergency_contact_phone) }}" target="_blank" rel="noopener">{{ $customer->emergency_contact_phone }}</a>@else - @endif</dd></div>
</dl>
<div class="admin-row-actions admin-page-actions">
    <a href="{{ route('admin.customers.edit', $customer) }}">Edit Data Pelanggan</a>
    <form method="POST" action="{{ route('admin.customers.destroy', $customer) }}" onsubmit="return confirm(@js('Hapus pelanggan ' . $customer->name . '? Dokumen privatnya ikut dihapus permanen. Booking terkait tetap tersimpan tanpa tautan pelanggan.'))">@csrf @method('DELETE')<button type="submit">Hapus Pelanggan</button></form>
</div>
@include('admin.customers._document-slots')
<h2 class="admin-section-title">Riwayat Booking</h2>
<div class="admin-table-wrap">
    <table class="admin-table">
        <thead><tr><th>Nomor</th><th>Mobil</th><th>Tanggal</th><th>Status</th><th>Tindakan</th></tr></thead>
        <tbody>
        @forelse($bookings as $booking)
            <tr>
                <td data-label="Nomor">{{ $booking->reference }}</td>
                <td data-label="Mobil">{{ $booking->car?->name ?? '-' }}</td>
                <td data-label="Tanggal">{{ $booking->pickup_date->format('d/m/Y') }}</td>
                <td data-label="Status">{{ $booking->effectiveStatus()->label() }}</td>
                <td data-label="Tindakan"><div class="admin-row-actions"><a href="{{ route('admin.bookings.show', $booking) }}">Detail Booking</a></div></td>
            </tr>
        @empty
            <tr><td colspan="5">Belum ada booking yang cocok.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
{{ $bookings->links() }}
@endsection
