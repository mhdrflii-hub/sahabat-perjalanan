@extends('layouts.admin')

@section('title', 'Persyaratan Sewa')

@section('content')
    <div class="admin-content">
        <div class="section-heading"><div><p class="eyebrow">KONTEN WEBSITE</p><h1>Persyaratan sewa</h1></div><a class="button button-gold" href="{{ route('admin.requirements.create') }}">Tambah persyaratan</a></div>
        @if (session('status'))<p class="success-message">{{ session('status') }}</p>@endif
        <p class="admin-intro">Konten aktif digunakan bersama pada halaman utama, detail kendaraan, booking, dan syarat ketentuan.</p>
        <div class="admin-table-wrap"><table class="admin-table">
            <thead><tr><th>Judul</th><th>Kategori</th><th>Urutan</th><th>Status</th><th>Tindakan</th></tr></thead>
            <tbody>
                @forelse ($requirements as $requirement)
                    <tr>
                        <td data-label="Judul">{{ $requirement->title }}</td>
                        <td data-label="Kategori">{{ ['rental' => 'Penyewaan', 'self_drive' => 'Lepas kunci', 'with_driver' => 'Dengan Driver'][$requirement->category] ?? $requirement->category }}</td>
                        <td data-label="Urutan">{{ $requirement->sort_order }}</td><td data-label="Status">{{ $requirement->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                        <td data-label="Tindakan"><a class="text-link" href="{{ route('admin.requirements.edit', $requirement) }}">Ubah</a>
                            <form class="inline-form" method="post" action="{{ route('admin.requirements.destroy', $requirement) }}" onsubmit="return confirm(@js('Hapus persyaratan "' . $requirement->title . '"? Tindakan ini tidak dapat dibatalkan.'))">@csrf @method('DELETE')<button class="text-link" type="submit">Hapus</button></form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">Belum ada persyaratan.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        {{ $requirements->links() }}
    </div>
@endsection
