@extends('layouts.app')

@section('title', 'Booking '.$car->name)

@section('content')
    @php
        $selectedServiceType = old('service_type');

        if (! in_array($selectedServiceType, $availableBookingServices, true)) {
            $selectedServiceType = in_array('self_drive', $availableBookingServices, true) ? 'self_drive' : 'with_driver';
        }
    @endphp
    <section class="page-hero"><div class="container"><p class="eyebrow">AJUKAN BOOKING</p><h1>{{ $car->name }}</h1><p>Isi data perjalanan dan penyewa. Pengajuan menahan tanggal sementara maksimal 24 jam, tetapi belum mengonfirmasi kendaraan. Admin akan memeriksa ketersediaan dan menghubungi Anda melalui WhatsApp secara manual.</p></div></section>
    <section class="section"><div class="container booking-layout">
        <form class="booking-form" method="post" action="{{ route('bookings.store') }}">
            @csrf
            <input type="hidden" name="car_id" value="{{ $car->id }}">
            @if ($errors->any())<div class="form-error"><p>Periksa kembali informasi berikut:</p><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            <div class="booking-section"><p class="eyebrow">01 · RENCANA PERJALANAN</p>
                <label for="service_type">Jenis layanan</label>
                <select id="service_type" name="service_type" required>
                    <option value="self_drive" @selected($selectedServiceType === 'self_drive') @disabled(! in_array('self_drive', $availableBookingServices, true))>Lepas kunci{{ in_array('self_drive', $availableBookingServices, true) ? '' : ' — tarif belum tersedia' }}</option>
                    <option value="with_driver" @selected($selectedServiceType === 'with_driver') @disabled(! in_array('with_driver', $availableBookingServices, true))>Dengan sopir{{ in_array('with_driver', $availableBookingServices, true) ? '' : ' — tarif belum tersedia' }}</option>
                </select>
                <div class="form-row"><div><label for="pickup_date">Tanggal pengambilan</label><input id="pickup_date" name="pickup_date" type="date" min="{{ now()->toDateString() }}" value="{{ old('pickup_date') }}" required></div>
                <div><label for="return_date">Tanggal pengembalian</label><input id="return_date" name="return_date" type="date" min="{{ old('pickup_date', now()->toDateString()) }}" max="{{ today()->addDays(365)->toDateString() }}" value="{{ old('return_date') }}" required></div></div>
                <div class="form-row"><div><label for="pickup_location">Lokasi pengambilan</label><input id="pickup_location" name="pickup_location" value="{{ old('pickup_location') }}" maxlength="255" required></div>
                <div><label for="return_location">Lokasi pengembalian</label><input id="return_location" name="return_location" value="{{ old('return_location') }}" maxlength="255" required></div></div>
            </div>
            <div class="booking-section"><p class="eyebrow">02 · DATA PENYEWA</p>
                <label for="customer_name">Nama lengkap</label><input id="customer_name" name="customer_name" value="{{ old('customer_name') }}" maxlength="255" required autocomplete="name">
                <label for="customer_whatsapp">Nomor WhatsApp</label><input id="customer_whatsapp" name="customer_whatsapp" value="{{ old('customer_whatsapp') }}" maxlength="25" required autocomplete="tel" placeholder="Contoh: 0812 3456 7890">
                <label for="customer_email">Email (opsional)</label><input id="customer_email" name="customer_email" type="email" value="{{ old('customer_email') }}" maxlength="255" autocomplete="email">
                <label for="customer_notes">Catatan tambahan (opsional)</label><textarea id="customer_notes" name="customer_notes" maxlength="2000" rows="3">{{ old('customer_notes') }}</textarea>
            </div>
            <div class="requirements-card booking-requirements" id="self-drive-requirements">
                <p class="eyebrow">PERSYARATAN LEPAS KUNCI</p>
                <ul><li>Foto asli KTP, SIM A, dan Kartu Keluarga.</li><li>Deposit jaminan sewa dalam/luar kota Rp2.000.000 atau dengan Motor, STNK, Kunci &amp; KTP.</li><li>Alamat KTP sesuai dengan alamat rumah.</li></ul>
                <label class="checkbox-label"><input type="checkbox" name="requirements_confirmed" value="1" @checked(old('requirements_confirmed'))><span>Saya telah membaca dan dapat memenuhi persyaratan lepas kunci.</span></label>
            </div>
            <p class="data-note">Tanggal dihitung sebagai hari kalender: tanggal yang sama = 1 hari; selisih tanggal = jumlah hari sewa. Paket mingguan dihitung 7 hari dan bulanan 30 hari. Total final ditentukan server dari tarif database.</p>
            <button type="submit" class="button button-gold">Kirim untuk ditinjau admin</button>
        </form>
        <aside class="booking-aside"><p class="eyebrow">INFORMASI HARGA</p><h2>{{ $car->name }}</h2>
            @include('vehicles.partials.pricing-options', ['pricing' => $car->pricing])
            <div class="notice"><strong>Perlu diketahui</strong><p>Pengajuan menahan tanggal sementara maksimal 24 jam, tetapi kendaraan belum dikonfirmasi. Admin akan mengecek ketersediaan dan menghubungi Anda melalui WhatsApp secara manual.</p></div>
            <a class="text-link" href="{{ route('terms') }}">Baca syarat &amp; ketentuan →</a>
        </aside>
    </div></section>
@endsection
