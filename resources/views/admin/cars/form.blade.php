<form id="car-form" class="admin-form" method="post" action="{{ $action }}" enctype="multipart/form-data">
    @csrf
    @if ($editing) @method('PUT') @endif
    @if ($errors->any())<div class="form-error"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <label for="name">Nama kendaraan</label><input id="name" name="name" value="{{ old('name', $car->name) }}" required maxlength="255">
    <label for="slug">Slug URL</label><input id="slug" name="slug" value="{{ old('slug', $car->slug) }}" required maxlength="255">
    <label for="category_id">Kategori</label><select id="category_id" name="category_id"><option value="">Pilih kategori</option>@foreach ($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id', $car->category_id) == $category->id)>{{ $category->name }}</option>@endforeach</select>
    <div class="form-row"><div><label for="make">Merek (opsional)</label><input id="make" name="make" value="{{ old('make', $car->make) }}"></div><div><label for="model">Tipe (opsional)</label><input id="model" name="model" value="{{ old('model', $car->model) }}"></div></div>
    <div class="form-row"><div><label for="fuel_type">Jenis bahan bakar (BBM)</label><input id="fuel_type" name="fuel_type" value="{{ old('fuel_type', $car->fuel_type) }}" placeholder="Bensin / Diesel / Hybrid"></div><div><label for="transmission">Transmisi</label><input id="transmission" name="transmission" value="{{ old('transmission', $car->transmission) }}" placeholder="Matic / Manual"></div></div>
    <div class="form-row"><div><label for="year">Tahun</label><input id="year" name="year" type="number" min="1900" max="{{ now()->year + 1 }}" value="{{ old('year', $car->year) }}"></div></div>
    <div class="form-row"><div><label for="passenger_capacity">Kapasitas kursi</label><input id="passenger_capacity" name="passenger_capacity" type="number" min="1" max="50" value="{{ old('passenger_capacity', $car->passenger_capacity) }}"></div><div><label for="luggage_capacity">Kapasitas bagasi</label><input id="luggage_capacity" name="luggage_capacity" type="number" min="0" max="50" value="{{ old('luggage_capacity', $car->luggage_capacity) }}"></div></div>
    <label for="unit_count">Jumlah unit fisik</label><input id="unit_count" name="unit_count" type="number" min="1" max="100" value="{{ old('unit_count', $car->unit_count ?? 1) }}" required>
    <p class="data-note">Pastikan jumlah unit sesuai armada fisik. Nilai awal 1 digunakan sebagai batas aman dan perlu dikonfirmasi.</p>
    <label for="description">Deskripsi</label><textarea id="description" name="description" rows="4" maxlength="5000">{{ old('description', $car->description) }}</textarea>
    <label for="features">Fasilitas (satu item per baris)</label><textarea id="features" name="features" rows="4" maxlength="3000">{{ old('features', is_array($car->features) ? implode("\n", $car->features) : '') }}</textarea>
    <label for="images">Foto kendaraan (maks. 10 foto, JPG/PNG/WebP, 5 MB per file; metadata lokasi/EXIF dibersihkan otomatis)</label><input id="images" name="images[]" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple>
    @if ($editing && $car->images->isNotEmpty())
        <div class="image-admin-grid">@foreach ($car->images as $image)
            <div><img src="{{ Storage::disk('public')->url($image->image_path) }}" alt="{{ $image->alt_text ?: $car->name }}">
                <button class="text-link" type="submit" form="delete-car-image-{{ $image->id }}">Hapus foto</button>
            </div>
        @endforeach</div>
    @endif
    <input type="hidden" name="is_active" value="0">
    <label class="checkbox-label"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $car->is_active))><span>Kendaraan aktif dan tampil di halaman publik</span></label>
    <p class="data-note">Informasi spesifikasi dan tarif tidak diisi dengan data perkiraan. Tarif dapat diatur terpisah pada menu Pengaturan Harga.</p>
    <div class="form-actions"><a class="button button-outline-dark" href="{{ route('admin.cars.index') }}">Kembali</a><button class="button button-gold" type="submit">Simpan kendaraan</button></div>
</form>
@if ($editing && $car->images->isNotEmpty())
    @foreach ($car->images as $image)
        <form id="delete-car-image-{{ $image->id }}" method="post" action="{{ route('admin.cars.images.destroy', $image) }}" hidden onsubmit="return confirm(@js('Hapus foto armada ' . $car->name . ' ini? Tindakan ini tidak dapat dibatalkan.'))">@csrf @method('DELETE')</form>
    @endforeach
@endif
