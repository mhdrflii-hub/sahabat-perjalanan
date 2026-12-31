@extends('layouts.admin')
@section('title', 'Detail Data Pelanggan')
@section('content')
<h1>{{ $customer->name }}</h1>
@if(session('status'))<p class="success-message">{{ session('status') }}</p>@endif
@if($errors->any())<div class="form-error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<dl class="admin-detail-list">
    <div><dt>Nomor WhatsApp</dt><dd>{{ $customer->whatsapp }}</dd></div>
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
    <form method="POST" action="{{ route('admin.customers.destroy', $customer) }}" onsubmit="return confirm('Hapus pelanggan ini? Dokumen privatnya ikut dihapus permanen. Booking terkait tetap tersimpan tanpa tautan pelanggan.')">@csrf @method('DELETE')<button type="submit">Hapus Pelanggan</button></form>
</div>
<h2 class="admin-section-title">Dokumen Pelanggan</h2>
<p>Dokumen disimpan privat dan hanya dapat dibuka admin yang login. Upload KTP, SIM, dan KK masing-masing di slotnya; upload baru menggantikan file lama pada slot yang sama.</p>
@php
    $documentSlots = ['KTP' => 'Foto KTP', 'SIM' => 'Foto SIM', 'KK' => 'Foto KK'];
    $slotDocuments = [];
    foreach (array_keys($documentSlots) as $slotType) {
        $slotDocuments[$slotType] = $customer->documents->firstWhere('document_type', $slotType);
    }
    $slotDocumentIds = collect($slotDocuments)->filter()->pluck('id')->all();
    $otherDocuments = $customer->documents->reject(fn ($document) => in_array($document->id, $slotDocumentIds, true));
@endphp
<div class="admin-document-slots">
    @foreach($documentSlots as $slotType => $slotLabel)
        @php $slotDocument = $slotDocuments[$slotType]; @endphp
        <section class="admin-document-slot" aria-label="{{ $slotLabel }}">
            <h3>{{ $slotLabel }}</h3>
            @if($slotDocument)
                <p class="admin-document-status is-uploaded">Sudah diunggah · {{ $slotDocument->created_at->format('d/m/Y H:i') }}</p>
                <a class="admin-document-file" href="{{ route('admin.customers.documents.show', [$customer, $slotDocument]) }}" target="_blank" rel="noopener">{{ $slotDocument->original_name }}</a>
            @else
                <p class="admin-document-status">Belum diunggah</p>
            @endif
            <form method="POST" action="{{ route('admin.customers.documents.store', $customer) }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="document_type" value="{{ $slotType }}">
                <input type="file" name="document" accept="image/jpeg,image/png,image/webp,application/pdf" required aria-label="File {{ $slotLabel }}">
                <button class="button button-dark" type="submit">{{ $slotDocument ? 'Ganti '.$slotLabel : 'Upload '.$slotLabel }}</button>
            </form>
            @if($slotDocument)
                <div class="admin-row-actions">
                    <form method="POST" action="{{ route('admin.customers.documents.destroy', [$customer, $slotDocument]) }}" onsubmit="return confirm('Hapus {{ $slotLabel }} ini?')">@csrf @method('DELETE')<button type="submit">Hapus {{ $slotType }}</button></form>
                </div>
            @endif
        </section>
    @endforeach
</div>
@if($otherDocuments->isNotEmpty())
    <h3>Dokumen Lainnya</h3>
    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead><tr><th>Jenis</th><th>File</th><th>Diunggah</th><th>Tindakan</th></tr></thead>
            <tbody>
            @foreach($otherDocuments as $document)
                <tr>
                    <td data-label="Jenis">{{ $document->document_type }}</td>
                    <td data-label="File"><a href="{{ route('admin.customers.documents.show', [$customer, $document]) }}" target="_blank" rel="noopener">{{ $document->original_name }}</a></td>
                    <td data-label="Diunggah">{{ $document->created_at->format('d/m/Y H:i') }}</td>
                    <td data-label="Tindakan"><div class="admin-row-actions"><form method="POST" action="{{ route('admin.customers.documents.destroy', [$customer, $document]) }}" onsubmit="return confirm('Hapus dokumen ini?')">@csrf @method('DELETE')<button type="submit">Hapus</button></form></div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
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
                <td data-label="Status">{{ $booking->status->label() }}</td>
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
