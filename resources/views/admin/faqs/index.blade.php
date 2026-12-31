@extends('layouts.admin')

@section('title', 'FAQ')

@section('content')
    <div class="admin-content">
        <div class="section-heading"><div><p class="eyebrow">KONTEN WEBSITE</p><h1>FAQ</h1></div><a class="button button-gold" href="{{ route('admin.faqs.create') }}">Tambah FAQ</a></div>
        @if (session('status'))<p class="success-message">{{ session('status') }}</p>@endif
        <p class="admin-intro">FAQ aktif ditampilkan di halaman utama. Pastikan informasi kebijakan sudah dikonfirmasi sebelum diterbitkan.</p>
        <div class="admin-table-wrap"><table class="admin-table">
            <thead><tr><th>Pertanyaan</th><th>Urutan</th><th>Status</th><th>Tindakan</th></tr></thead>
            <tbody>
                @forelse ($faqs as $faq)
                    <tr>
                        <td data-label="Pertanyaan">{{ $faq->question }}</td><td data-label="Urutan">{{ $faq->sort_order }}</td><td data-label="Status">{{ $faq->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                        <td data-label="Tindakan"><a class="text-link" href="{{ route('admin.faqs.edit', $faq) }}">Ubah</a>
                            <form class="inline-form" method="post" action="{{ route('admin.faqs.destroy', $faq) }}" onsubmit="return confirm(@js('Hapus FAQ "' . $faq->question . '"? Tindakan ini tidak dapat dibatalkan.'))">@csrf @method('DELETE')<button class="text-link" type="submit">Hapus</button></form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4">Belum ada FAQ.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        {{ $faqs->links() }}
    </div>
@endsection
