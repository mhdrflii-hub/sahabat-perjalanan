@extends('layouts.admin')

@section('title', 'Pengaturan Website')

@section('content')
    <div class="admin-content"><p class="eyebrow">KONFIGURASI BISNIS</p><h1>Pengaturan website</h1>
        <p class="admin-intro">Informasi rekening yang diisi di sini hanya tersimpan untuk admin dan TIDAK ditampilkan ke pelanggan/publik. Kosongkan jika belum dikonfirmasi client.</p>
        @if (session('status'))<p class="success-message">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="form-error"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form class="admin-form settings-form" method="post" action="{{ route('admin.settings.update') }}">
            @csrf @method('PUT')
            @foreach ($fields as $key => $field)
                <label for="{{ $key }}">{{ $field['label'] }}</label>
                @php($fieldValue = old($key, $settings[$key] ?? ''))
                <input id="{{ $key }}" name="{{ $key }}" @if ($key === 'whatsapp') type="tel" inputmode="tel" @elseif ($key === 'business_email') type="email" @endif value="{{ is_scalar($fieldValue) ? $fieldValue : '' }}" maxlength="255">
            @if (!is_scalar($fieldValue) || trim((string) $fieldValue) === '')<small>Belum diisi — menunggu data client.</small>@endif
        @endforeach
        <button class="button button-gold" type="submit">Simpan pengaturan</button>
        </form>
    </div>
@endsection
