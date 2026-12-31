@extends('layouts.admin')

@section('title', 'Ubah Harga '.$pricing->car->name)

@section('content')
    <section class="admin-page"><div class="admin-panel admin-panel-wide">
        <p class="eyebrow">PENGATURAN HARGA</p><h1>{{ $pricing->car->name }}</h1>
        <p>Harga resmi dari daftar klien sudah terisi. Biarkan kolom kosong jika harga belum tersedia. Jangan menebak tarif layanan dengan Driver.</p>
        @if($pricing->car->slug === 'alphard-g')<p class="data-note">Alphard G terkunci: booking online khusus bulanan Rp45.000.000. Tarif harian, mingguan, dan Dengan Driver hubungi admin.</p>@endif
        @if($pricing->car->slug === 'hiace')<p class="data-note">Hiace terkunci: semua tarif hubungi admin.</p>@endif
        @if ($errors->any())<div class="form-error">Periksa kembali nilai harga yang dimasukkan.</div>@endif
        <form method="post" action="{{ route('admin.pricing.update', $pricing) }}" class="price-form">
            @csrf @method('PUT')
            @foreach ([
                'daily_price' => 'Harian lepas kunci',
                'weekly_price' => 'Mingguan lepas kunci',
                'monthly_price' => 'Bulanan lepas kunci',
                'driver_daily_price' => 'Harian dengan Driver (perlu konfirmasi)',
                'driver_weekly_price' => 'Mingguan dengan Driver (perlu konfirmasi)',
                'driver_monthly_price' => 'Bulanan dengan Driver (perlu konfirmasi)',
            ] as $field => $label)
                <label for="{{ $field }}">{{ $label }}</label>
                @php $locked = $pricing->car->slug === 'hiace' || ($pricing->car->slug === 'alphard-g' && $field !== 'monthly_price'); @endphp
                <input id="{{ $field }}" name="{{ $field }}" type="number" min="0" step="1" value="{{ old($field, $pricing->{$field}) }}" placeholder="{{ $locked ? 'Hubungi admin' : 'Belum tersedia' }}" @disabled($locked || $pricing->car->slug === 'alphard-g')>
                @error($field)<span class="field-error">{{ $message }}</span>@enderror
            @endforeach
            <div class="form-actions"><a class="button button-outline-dark" href="{{ route('admin.pricing.index') }}">Batal</a><button class="button button-gold" type="submit">Simpan harga</button></div>
        </form>
    </div></section>
@endsection
