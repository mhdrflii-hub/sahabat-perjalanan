@extends('layouts.admin')

@section('title', 'Driver')

@section('content')
    <div class="admin-content">
        <p class="eyebrow">TIM OPERASIONAL</p>
        <h1>Manajemen Driver</h1>
        <p class="admin-intro">Kelola kontak, status ketersediaan, dan riwayat penugasan Driver.</p>
        @if (session('status'))<p class="success-message">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="form-error">{{ $errors->first() }}</div>@endif

        <section class="admin-detail-card">
            <h2>Tambah Driver</h2>
            <form method="post" action="{{ route('admin.drivers.store') }}" class="admin-form compact-form">
                @csrf
                <label>Nama<input name="name" value="{{ old('name') }}" required maxlength="255"></label>
                <label>WhatsApp<input name="whatsapp" value="{{ old('whatsapp') }}" required maxlength="25"></label>
                <label>Nomor SIM<input name="license_number" value="{{ old('license_number') }}" maxlength="100"></label>
                <label>Status<select name="availability_status" required><option value="available">Tersedia</option><option value="unavailable" @selected(old('availability_status') === 'unavailable')>Tidak tersedia</option></select></label>
                <label>Catatan admin<textarea name="admin_notes" maxlength="1000">{{ old('admin_notes') }}</textarea></label>
                <button class="button button-gold" type="submit">Simpan Driver</button>
            </form>
        </section>

        <form class="admin-filters" method="get" action="{{ route('admin.drivers.index') }}">
            <input name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Cari nama atau WhatsApp" aria-label="Cari Driver">
            <select name="status" aria-label="Filter ketersediaan"><option value="">Semua status</option><option value="available" @selected(($filters['status'] ?? '') === 'available')>Tersedia</option><option value="unavailable" @selected(($filters['status'] ?? '') === 'unavailable')>Tidak tersedia</option></select>
            <button class="button button-dark" type="submit">Filter</button>
        </form>

        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th>Nama</th><th>WhatsApp</th><th>SIM</th><th>Status</th><th>Riwayat</th><th>Tindakan</th></tr></thead>
                <tbody>
                    @forelse ($drivers as $driver)
                        <tr>
                            <td data-label="Nama">{{ $driver->name }}</td>
                            <td data-label="WhatsApp">{{ $driver->whatsapp }}</td>
                            <td data-label="SIM">{{ $driver->license_number ?: 'Belum diisi' }}</td>
                            <td data-label="Status">{{ $driver->availability_status === 'available' ? 'Tersedia' : 'Tidak tersedia' }}</td>
                            <td data-label="Riwayat"><a class="text-link" href="{{ route('admin.drivers.show', $driver) }}">{{ number_format($driver->bookings_count, 0, ',', '.') }} penugasan</a></td>
                            <td data-label="Tindakan">
                                <details class="driver-edit">
                                    <summary class="text-link">Edit data</summary>
                                    <form method="post" action="{{ route('admin.drivers.update', $driver) }}" class="admin-form driver-edit-form">
                                        @csrf
                                        @method('PUT')
                                        <label>Nama<input name="name" value="{{ $driver->name }}" required maxlength="255"></label>
                                        <label>WhatsApp<input name="whatsapp" value="{{ $driver->whatsapp }}" required maxlength="25"></label>
                                        <label>Nomor SIM<input name="license_number" value="{{ $driver->license_number }}" maxlength="100"></label>
                                        <label>Status<select name="availability_status" required><option value="available" @selected($driver->availability_status === 'available')>Tersedia</option><option value="unavailable" @selected($driver->availability_status === 'unavailable')>Tidak tersedia</option></select></label>
                                        <label>Catatan admin<textarea name="admin_notes" maxlength="1000">{{ $driver->admin_notes }}</textarea></label>
                                        <button class="button button-gold" type="submit">Simpan perubahan</button>
                                    </form>
                                </details>
                                @if ($driver->bookings_count === 0)
                                    <form method="post" action="{{ route('admin.drivers.destroy', $driver) }}" class="inline-form" onsubmit="return confirm(@js('Hapus driver ' . $driver->name . '? Tindakan ini tidak dapat dibatalkan.'))">@csrf @method('DELETE')<button class="text-link" type="submit">Hapus</button></form>
                                @else
                                    <span class="data-note">Data berisi riwayat</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6">Belum ada data Driver.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $drivers->links() }}
    </div>
@endsection
