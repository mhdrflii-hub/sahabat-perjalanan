<form class="admin-form" method="post" action="{{ $action }}">
    @csrf
    @if ($editing) @method('PUT') @endif
    @if ($errors->any())<div class="form-error"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <label for="question">Pertanyaan</label><input id="question" name="question" value="{{ old('question', $faq->question) }}" maxlength="190" required>
    <label for="slug">Slug</label><input id="slug" name="slug" value="{{ old('slug', $faq->slug) }}" maxlength="190" required>
    <label for="answer">Jawaban</label><textarea id="answer" name="answer" rows="5" maxlength="5000" required>{{ old('answer', $faq->answer) }}</textarea>
    <label for="sort_order">Urutan tampil</label><input id="sort_order" name="sort_order" type="number" min="0" max="65535" value="{{ old('sort_order', $faq->sort_order ?? 0) }}">
    <input type="hidden" name="is_active" value="0">
    <label class="checkbox-label"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $faq->is_active))><span>Tampilkan FAQ di website</span></label>
    <div class="form-actions"><a class="button button-outline-dark" href="{{ route('admin.faqs.index') }}">Kembali</a><button class="button button-gold" type="submit">Simpan FAQ</button></div>
</form>
