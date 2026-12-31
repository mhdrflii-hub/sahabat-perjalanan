@extends('layouts.admin')

@section('title', 'Kategori Mobil')

@section('content')
    <div class="admin-content"><p class="eyebrow">KATEGORI ARMADA</p><h1>Kategori mobil</h1>
        @if (session('status'))<p class="success-message">{{ session('status') }}</p>@endif
        @if ($errors->any())
            <div class="form-error" role="alert">
                <p>Periksa kembali data kategori:</p>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @php($oldFormContext = old('form_context'))
        <section class="admin-detail-card"><h2>Tambah kategori</h2><form method="post" action="{{ route('admin.categories.store') }}" class="admin-filters">@csrf<input type="hidden" name="form_context" value="category_create"><input name="name" value="{{ $oldFormContext === 'category_create' ? old('name') : '' }}" placeholder="Nama kategori" required maxlength="100"><button class="button button-gold" type="submit">Tambah</button></form></section>
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Kategori</th><th>Slug</th><th>Jumlah kendaraan</th><th>Tindakan</th></tr></thead><tbody>
            @foreach ($categories as $category)
                <tr><td data-label="Kategori"><form method="post" action="{{ route('admin.categories.update', $category) }}" class="inline-edit">@csrf @method('PUT')<input type="hidden" name="form_context" value="category_edit_{{ $category->id }}"><input name="name" value="{{ $oldFormContext === 'category_edit_'.$category->id ? old('name') : $category->name }}" required maxlength="100"><button class="text-link" type="submit">Simpan</button></form></td><td data-label="Slug">{{ $category->slug }}</td><td data-label="Jumlah kendaraan">{{ $category->cars_count }}</td><td data-label="Tindakan"><form method="post" action="{{ route('admin.categories.destroy', $category) }}" onsubmit="return confirm(@js('Hapus kategori ' . $category->name . '? Tindakan ini tidak dapat dibatalkan.'))">@csrf @method('DELETE')<button class="text-link" type="submit">Hapus</button></form></td></tr>
            @endforeach
        </tbody></table></div>
    </div>
@endsection
