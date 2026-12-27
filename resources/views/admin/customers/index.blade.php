@extends('layouts.admin')
@section('title', 'Data Pelanggan')
@section('content')
<div style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;align-items:center">
<h1>Data Pelanggan</h1>
<a href="{{ route('admin.customers.create') }}">+ Tambah Pelanggan Manual</a>
</div>
@if(session('status'))<p>{{ session('status') }}</p>@endif
<form method="GET" action="{{ route('admin.customers.index') }}" style="margin:1rem 0;display:flex;gap:.5rem">
<input type="search" name="q" value="{{ $search }}" placeholder="Cari nama atau nomor WhatsApp" style="flex:1;padding:.6rem">
<button type="submit">Cari</button>
</form>
<table style="width:100%;border-collapse:collapse">
<thead><tr><th style="text-align:left">Nama</th><th style="text-align:left">WhatsApp</th><th style="text-align:left">Email</th><th>Booking</th><th>Dokumen</th><th></th></tr></thead>
<tbody>
@forelse($customers as $customer)
<tr><td>{{ $customer->name }}</td><td>{{ $customer->whatsapp }}</td><td>{{ $customer->email ?? '-' }}</td><td>{{ $customer->bookings_count }}</td><td>{{ $customer->documents_count }}</td><td><a href="{{ route('admin.customers.show', $customer) }}">Detail</a> · <a href="{{ route('admin.customers.edit', $customer) }}">Edit</a> <form method="POST" action="{{ route('admin.customers.destroy', $customer) }}" style="display:inline" onsubmit="return confirm('Hapus pelanggan ini? Dokumen privatnya ikut dihapus permanen. Booking terkait tetap tersimpan tanpa tautan pelanggan.')">@csrf @method('DELETE')<button type="submit">Hapus</button></form></td></tr>
@empty
<tr><td colspan="6">Belum ada data pelanggan manual.</td></tr>
@endforelse
</tbody></table>
{{ $customers->links() }}
@if($derivedCustomers->isNotEmpty())
<h2 style="margin-top:2rem">Pelanggan dari Booking (belum tersimpan)</h2>
<table style="width:100%;border-collapse:collapse"><thead><tr><th style="text-align:left">Nama</th><th style="text-align:left">WhatsApp</th><th>Booking</th><th></th></tr></thead><tbody>
@foreach($derivedCustomers as $derived)
<tr><td>{{ $derived->customer_name }}</td><td>{{ $derived->customer_whatsapp }}</td><td>{{ $derived->bookings_count }}</td><td><a href="{{ route('admin.customers.create', ['name' => $derived->customer_name, 'whatsapp' => $derived->customer_whatsapp]) }}">Simpan sebagai Data Pelanggan</a></td></tr>
@endforeach
</tbody></table>
@endif
@endsection
