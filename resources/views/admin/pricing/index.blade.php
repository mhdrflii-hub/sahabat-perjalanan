@extends('layouts.admin')

@section('title', 'Pengaturan Harga')

@section('content')
    <section class="section"><div class="container admin-content">
        <div class="section-heading"><div><p class="eyebrow">DASHBOARD ADMIN</p><h1>Pengaturan harga</h1></div></div>
        @if (session('status'))<p class="success-message">{{ session('status') }}</p>@endif
        <p>Ubah harga resmi di sini. Kolom kosong berarti tarif belum tersedia dan akan ditampilkan sebagai “Hubungi Admin untuk Informasi Harga”.</p>
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Kendaraan</th><th>Harian</th><th>Mingguan</th><th>Bulanan</th><th></th></tr></thead><tbody>
            @foreach ($pricings as $pricing)
                <tr><td data-label="Kendaraan">{{ $pricing->car->name }}</td><td data-label="Harian">{{ $pricing->daily_price === null ? 'Belum tersedia' : 'Rp'.number_format($pricing->daily_price, 0, ',', '.') }}</td><td data-label="Mingguan">{{ $pricing->weekly_price === null ? 'Belum tersedia' : 'Rp'.number_format($pricing->weekly_price, 0, ',', '.') }}</td><td data-label="Bulanan">{{ $pricing->monthly_price === null ? 'Belum tersedia' : 'Rp'.number_format($pricing->monthly_price, 0, ',', '.') }}</td><td data-label="Tindakan"><a class="text-link" href="{{ route('admin.pricing.edit', $pricing) }}">Ubah</a></td></tr>
            @endforeach
        </tbody></table></div>
        <p class="data-note">Tarif Driver belum tercantum dalam daftar resmi; isi hanya setelah dikonfirmasi pihak bisnis.</p>
    </div></section>
@endsection
