@extends('layouts.admin')
@section('title', 'Detail Data Pelanggan')
@section('content')
<h1>{{ $customer->name }}</h1>
@if(session('status'))<p>{{ session('status') }}</p>@endif
@if($errors->any())<div><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<dl>
<dt>Nomor WhatsApp</dt><dd>{{ $customer->whatsapp }}</dd>
<dt>Email</dt><dd>{{ $customer->email ?? '-' }}</dd>
<dt>Alamat</dt><dd>{{ $customer->address ?? '-' }}</dd>
<dt>Catatan admin</dt><dd>{{ $customer->admin_notes ?? '-' }}</dd>
</dl>
<p><a href="{{ route('admin.customers.edit', $customer) }}">Edit Data Pelanggan</a></p><form method="POST" action="{{ route('admin.customers.destroy', $customer) }}" onsubmit="return confirm('Hapus pelanggan ini? Dokumen privatnya ikut dihapus permanen. Booking terkait tetap tersimpan tanpa tautan pelanggan.')">@csrf @method('DELETE')<button type="submit">Hapus Pelanggan</button></form>
<h2>Dokumen Pelanggan</h2>
<p>Dokumen disimpan privat dan hanya dapat dibuka admin yang login.</p>
<form method="POST" action="{{ route('admin.customers.documents.store', $customer) }}" enctype="multipart/form-data" style="display:flex;gap:.5rem;flex-wrap:wrap;margin:1rem 0">
@csrf
<select name="document_type" required><option value="KTP">KTP</option><option value="KK">KK</option><option value="SIM">SIM</option><option value="Lainnya">Dokumen lain</option></select>
<input type="file" name="documents[]" accept="image/jpeg,image/png,image/webp,application/pdf" multiple required>
<button type="submit">Upload Dokumen</button>
</form>
<table style="width:100%;border-collapse:collapse"><thead><tr><th style="text-align:left">Jenis</th><th style="text-align:left">File</th><th style="text-align:left">Diunggah</th><th></th></tr></thead><tbody>
@forelse($customer->documents as $document)
<tr><td>{{ $document->document_type }}</td><td><a href="{{ route('admin.customers.documents.show', [$customer, $document]) }}" target="_blank" rel="noopener">{{ $document->original_name }}</a></td><td>{{ $document->created_at->format('d/m/Y H:i') }}</td><td><form method="POST" action="{{ route('admin.customers.documents.destroy', [$customer, $document]) }}" onsubmit="return confirm('Hapus dokumen ini?')">@csrf @method('DELETE')<button type="submit">Hapus</button></form></td></tr>
@empty<tr><td colspan="4">Belum ada dokumen.</td></tr>@endforelse
</tbody></table>
<h2 style="margin-top:2rem">Riwayat Booking</h2>
<table style="width:100%;border-collapse:collapse"><thead><tr><th style="text-align:left">Nomor</th><th style="text-align:left">Mobil</th><th style="text-align:left">Tanggal</th><th style="text-align:left">Status</th><th></th></tr></thead><tbody>
@forelse($bookings as $booking)
<tr><td>{{ $booking->reference }}</td><td>{{ $booking->car?->name ?? '-' }}</td><td>{{ $booking->pickup_date->format('d/m/Y') }}</td><td>{{ $booking->status->label() }}</td><td><a href="{{ route('admin.bookings.show', $booking) }}">Detail Booking</a></td></tr>
@empty<tr><td colspan="5">Belum ada booking yang cocok.</td></tr>@endforelse
</tbody></table>
{{ $bookings->links() }}
@endsection
