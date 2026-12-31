@extends('layouts.admin')

@section('title', 'Manajemen Armada')

@section('content')
    <div class="admin-content">
        <div class="section-heading"><div><p class="eyebrow">DATA KENDARAAN</p><h1>Manajemen armada</h1></div><a class="button button-gold" href="{{ route('admin.cars.create') }}">Tambah kendaraan</a></div>
        <p class="admin-intro">Setiap baris mewakili jenis kendaraan di katalog, bukan jumlah unit fisik. Jumlah unit aktual belum dikonfirmasi.</p>
        @if (session('status'))<p class="success-message">{{ session('status') }}</p>@endif
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Nama jenis kendaraan</th><th>Kategori</th><th>Tarif harian</th><th>Aktivitas booking hari ini</th><th>Tindakan</th></tr></thead><tbody>
            @forelse ($cars as $car)
                <tr><td data-label="Nama jenis kendaraan">{{ $car->name }}</td><td data-label="Kategori">{{ $car->category?->name ?? 'Belum dikategorikan' }}</td>
                    <td data-label="Tarif harian">{{ $car->pricing?->daily_price === null ? 'Belum tersedia' : 'Rp'.number_format($car->pricing->daily_price, 0, ',', '.') }}</td>
                    <td data-label="Aktivitas booking hari ini">{{ ! $car->is_active ? 'Jenis nonaktif' : ($car->current_booking_count > 0 ? 'Ada booking untuk jenis ini hari ini' : 'Tidak ada booking untuk jenis ini hari ini') }}</td>
                    <td data-label="Tindakan"><a class="text-link" href="{{ route('admin.cars.edit', $car) }}">Ubah</a>
                        @if ($car->pricing)<span> · </span><a class="text-link" href="{{ route('admin.pricing.edit', $car->pricing) }}">Harga</a>@else<span>·</span><form class="inline-form" method="post" action="{{ route('admin.pricing.store', $car) }}">@csrf<button type="submit">Tambah harga</button></form>@endif
                        @if ($car->is_active)<form class="inline-form" method="post" action="{{ route('admin.cars.deactivate', $car) }}" onsubmit="return confirm(@js('Nonaktifkan armada ' . $car->name . '? Mobil tidak akan tampil untuk booking.'))">@csrf @method('DELETE')<button class="text-link" type="submit">Nonaktifkan</button></form>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">Belum ada data kendaraan.</td></tr>
            @endforelse
        </tbody></table></div>
        {{ $cars->links() }}
    </div>
@endsection
