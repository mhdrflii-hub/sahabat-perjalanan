<form class="admin-form" method="post" action="{{ $action }}">
    @csrf
    @if ($editing) @method('PUT') @endif
    @if ($errors->any())<div class="form-error"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <label for="title">Judul</label><input id="title" name="title" value="{{ old('title', $requirement->title) }}" maxlength="190" required>
    <label for="slug">Slug</label><input id="slug" name="slug" value="{{ old('slug', $requirement->slug) }}" maxlength="190" required>
    <label for="category">Kategori konten</label>
    <select id="category" name="category" required>
        <option value="rental" @selected(old('category', $requirement->category) === 'rental')>Penyewaan</option>
        <option value="self_drive" @selected(old('category', $requirement->category) === 'self_drive')>Lepas kunci</option>
        <option value="with_driver" @selected(old('category', $requirement->category) === 'with_driver')>Dengan Driver</option>
    </select>
    <label for="content">Isi persyaratan</label><textarea id="content" name="content" rows="5" maxlength="5000" required>{{ old('content', $requirement->content) }}</textarea>
    <label for="sort_order">Urutan tampil</label><input id="sort_order" name="sort_order" type="number" min="0" max="65535" value="{{ old('sort_order', $requirement->sort_order ?? 0) }}">
    <input type="hidden" name="is_active" value="0">
    <label class="checkbox-label"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $requirement->is_active))><span>Tampilkan di website</span></label>
    <div class="form-actions"><a class="button button-outline-dark" href="{{ route('admin.requirements.index') }}">Kembali</a><button class="button button-gold" type="submit">Simpan persyaratan</button></div>
</form>
