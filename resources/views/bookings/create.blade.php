@extends('layouts.app')

@section('title', 'Booking '.$car->name)
@section('robots', 'noindex,nofollow')

@section('content')
    @php
        $selectedServiceType = old('service_type');

        if (! in_array($selectedServiceType, $availableBookingServices, true)) {
            $selectedServiceType = in_array('self_drive', $availableBookingServices, true) ? 'self_drive' : 'with_driver';
        }
    @endphp
    <section class="page-hero"><div class="container"><p class="eyebrow">AJUKAN BOOKING</p><h1>{{ $car->name }}</h1><p>Isi data perjalanan dan penyewa. Pengajuan menahan tanggal sementara maksimal 24 jam, tetapi belum mengonfirmasi kendaraan. Admin akan memeriksa ketersediaan dan menghubungi Anda melalui WhatsApp secara manual.</p></div></section>
    <section class="section"><div class="container booking-layout">
        <form class="booking-form" method="post" action="{{ route('bookings.store') }}" data-booking-estimate data-estimate-url="{{ route('bookings.estimate') }}" data-whatsapp-url="{{ $businessWhatsappUrl }}" data-car-name="{{ $car->name }}" data-draft-url="{{ route('bookings.draft', $car) }}">
            @csrf
            <input type="hidden" name="car_id" value="{{ $car->id }}">
            <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
            @if (session('booking_error'))<div class="form-error" tabindex="-1" role="alert" data-form-errors><p>{{ session('booking_error') }}</p></div>@endif
            @if ($errors->any())<div class="form-error" id="booking-form-errors" tabindex="-1" role="alert" data-form-errors><p>Periksa kembali informasi berikut:</p><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            <div class="booking-section"><p class="eyebrow">01 · RENCANA PERJALANAN</p>
                <label for="service_type">Jenis layanan *</label>
                <select id="service_type" name="service_type" required @error('service_type') aria-invalid="true" aria-describedby="service_type-error" @enderror>
                    <option value="self_drive" @selected($selectedServiceType === 'self_drive') @disabled(! in_array('self_drive', $availableBookingServices, true))>Lepas kunci{{ in_array('self_drive', $availableBookingServices, true) ? '' : ' — tarif belum tersedia' }}</option>
                    <option value="with_driver" @selected($selectedServiceType === 'with_driver') @disabled(! in_array('with_driver', $availableBookingServices, true))>Dengan Driver{{ in_array('with_driver', $availableBookingServices, true) ? '' : ' — tarif belum tersedia' }}</option>
                </select>@error('service_type')<p class="field-error" id="service_type-error" role="alert">{{ $message }}</p>@enderror
                <div class="form-row"><div><label for="pickup_date">Tanggal pengambilan *</label><input id="pickup_date" name="pickup_date" type="date" min="{{ now()->toDateString() }}" max="{{ today()->addYear()->toDateString() }}" value="{{ old('pickup_date') }}" required @error('pickup_date') aria-invalid="true" aria-describedby="pickup_date-error" @enderror>@error('pickup_date')<p class="field-error" id="pickup_date-error" role="alert">{{ $message }}</p>@enderror</div>
                <div><label for="return_date">Tanggal pengembalian *</label><input id="return_date" name="return_date" type="date" min="{{ old('pickup_date', now()->toDateString()) }}" max="{{ today()->addYears(2)->toDateString() }}" value="{{ old('return_date') }}" required @error('return_date') aria-invalid="true" aria-describedby="return_date-error" @enderror>@error('return_date')<p class="field-error" id="return_date-error" role="alert">{{ $message }}</p>@enderror</div></div>
                <div class="form-row"><div><label for="pickup_location">Lokasi pengambilan *</label><input id="pickup_location" name="pickup_location" value="{{ old('pickup_location') }}" maxlength="255" required @error('pickup_location') aria-invalid="true" aria-describedby="pickup_location-error" @enderror>@error('pickup_location')<p class="field-error" id="pickup_location-error" role="alert">{{ $message }}</p>@enderror</div>
                <div><label for="return_location">Lokasi pengembalian *</label><input id="return_location" name="return_location" value="{{ old('return_location') }}" maxlength="255" required @error('return_location') aria-invalid="true" aria-describedby="return_location-error" @enderror>@error('return_location')<p class="field-error" id="return_location-error" role="alert">{{ $message }}</p>@enderror</div></div>
            </div>
            <div class="booking-section"><p class="eyebrow">02 · DATA PENYEWA</p>
                <label for="customer_name">Nama lengkap *</label><input id="customer_name" name="customer_name" value="{{ old('customer_name') }}" maxlength="255" required autocomplete="name" @error('customer_name') aria-invalid="true" aria-describedby="customer_name-error" @enderror>@error('customer_name')<p class="field-error" id="customer_name-error" role="alert">{{ $message }}</p>@enderror
                <label for="customer_whatsapp">Nomor WhatsApp *</label><input id="customer_whatsapp" name="customer_whatsapp" type="tel" inputmode="tel" value="{{ old('customer_whatsapp') }}" maxlength="25" required autocomplete="tel" placeholder="Contoh: 0812 3456 7890" @error('customer_whatsapp') aria-invalid="true" aria-describedby="customer_whatsapp-error" @enderror>@error('customer_whatsapp')<p class="field-error" id="customer_whatsapp-error" role="alert">{{ $message }}</p>@enderror
                <label for="customer_email">Email (opsional)</label><input id="customer_email" name="customer_email" type="email" value="{{ old('customer_email') }}" maxlength="255" autocomplete="email" @error('customer_email') aria-invalid="true" aria-describedby="customer_email-error" @enderror>@error('customer_email')<p class="field-error" id="customer_email-error" role="alert">{{ $message }}</p>@enderror
                <label for="customer_instagram">Instagram (opsional)</label><input id="customer_instagram" name="customer_instagram" value="{{ old('customer_instagram') }}" maxlength="255" placeholder="Contoh: @namaakun atau tempel tautan profil" @error('customer_instagram') aria-invalid="true" aria-describedby="customer_instagram-error" @enderror>@error('customer_instagram')<p class="field-error" id="customer_instagram-error" role="alert">{{ $message }}</p>@enderror
                <label for="customer_tiktok">TikTok (opsional)</label><input id="customer_tiktok" name="customer_tiktok" value="{{ old('customer_tiktok') }}" maxlength="255" placeholder="Contoh: @namaakun atau tempel tautan profil" @error('customer_tiktok') aria-invalid="true" aria-describedby="customer_tiktok-error" @enderror>@error('customer_tiktok')<p class="field-error" id="customer_tiktok-error" role="alert">{{ $message }}</p>@enderror
                <label for="emergency_contact_name">Nama kontak darurat *</label><input id="emergency_contact_name" name="emergency_contact_name" value="{{ old('emergency_contact_name') }}" maxlength="255" required @error('emergency_contact_name') aria-invalid="true" aria-describedby="emergency_contact_name-error" @enderror>@error('emergency_contact_name')<p class="field-error" id="emergency_contact_name-error" role="alert">{{ $message }}</p>@enderror
                <label for="emergency_contact_relation">Hubungan kontak darurat *</label>
                <select id="emergency_contact_relation" name="emergency_contact_relation" required @error('emergency_contact_relation') aria-invalid="true" aria-describedby="emergency_contact_relation-error" @enderror>
                    <option value="">Pilih hubungan</option>
                    @foreach(['Saudara kandung', 'Ayah', 'Ibu', 'Suami/Istri', 'Keluarga lainnya'] as $relation)
                        <option value="{{ $relation }}" @selected(old('emergency_contact_relation') === $relation)>{{ $relation }}</option>
                    @endforeach
                </select>@error('emergency_contact_relation')<p class="field-error" id="emergency_contact_relation-error" role="alert">{{ $message }}</p>@enderror
                <label for="emergency_contact_phone">Nomor WhatsApp/HP kontak darurat *</label><input id="emergency_contact_phone" name="emergency_contact_phone" type="tel" inputmode="tel" value="{{ old('emergency_contact_phone') }}" maxlength="25" required autocomplete="tel" placeholder="Contoh: 0812 3456 7890" @error('emergency_contact_phone') aria-invalid="true" aria-describedby="emergency_contact_phone-error" @enderror>@error('emergency_contact_phone')<p class="field-error" id="emergency_contact_phone-error" role="alert">{{ $message }}</p>@enderror
                <label for="customer_notes">Catatan tambahan (opsional)</label><textarea id="customer_notes" name="customer_notes" maxlength="2000" rows="3" @error('customer_notes') aria-invalid="true" aria-describedby="customer_notes-error" @enderror>{{ old('customer_notes') }}</textarea>@error('customer_notes')<p class="field-error" id="customer_notes-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="booking-estimate-sticky" data-estimate-sticky aria-live="polite" hidden>
                <span data-estimate-sticky-text></span>
                <a data-estimate-sticky-whatsapp href="{{ $businessWhatsappUrl }}" target="_blank" rel="noopener" hidden>Hubungi Admin</a>
            </div>
            <div class="requirements-card booking-requirements" id="self-drive-requirements">
                <p class="eyebrow">PERSYARATAN LEPAS KUNCI</p>
                <ul>
                    @forelse ($rentalRequirements->get('self_drive', collect()) as $requirement)
                        <li><strong>{{ $requirement->title }}:</strong> {{ $requirement->content }}</li>
                    @empty
                        <li>Konfirmasikan persyaratan lepas kunci langsung kepada Admin sebelum mengajukan booking.</li>
                    @endforelse
                </ul>
                <label class="checkbox-label"><input type="checkbox" name="requirements_confirmed" value="1" @checked(old('requirements_confirmed')) @error('requirements_confirmed') aria-invalid="true" aria-describedby="requirements_confirmed-error" @enderror><span>Saya telah membaca dan dapat memenuhi persyaratan lepas kunci. *</span></label>@error('requirements_confirmed')<p class="field-error" id="requirements_confirmed-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <p class="data-note">Tanggal dihitung sebagai hari kalender: tanggal yang sama = 1 hari; selisih tanggal = jumlah hari sewa. Paket mingguan dihitung 7 hari dan bulanan 30 hari.</p>
            <button type="submit" class="button button-gold">Kirim untuk ditinjau admin</button>
        </form>
        <aside class="booking-aside"><p class="eyebrow">INFORMASI HARGA</p><h2>{{ $car->name }}</h2>
            @include('vehicles.partials.pricing-options', ['pricing' => $car->pricing])
            @if (! in_array('with_driver', $availableBookingServices, true))
                <a class="button button-outline-dark" href="{{ $businessWhatsappUrl.'?text='.rawurlencode('Halo Sahabat Perjalanan, saya ingin menanyakan tarif layanan Dengan Driver untuk '.$car->name.'.') }}" target="_blank" rel="noopener">Tanyakan Tarif Dengan Driver</a>
            @endif
            <section class="booking-price-estimate" data-price-estimate aria-live="polite">
                <h3>Ringkasan estimasi</h3>
                <p data-estimate-message>Pilih tanggal pengambilan dan pengembalian untuk melihat estimasi biaya sewa.</p>
                <div data-estimate-details hidden>
                    <dl class="estimate-detail-list">
                        <div><dt>Kendaraan</dt><dd data-estimate-car></dd></div>
                        <div><dt>Layanan</dt><dd data-estimate-service></dd></div>
                        <div><dt>Pengambilan</dt><dd data-estimate-pickup></dd></div>
                        <div><dt>Pengembalian</dt><dd data-estimate-return></dd></div>
                        <div><dt>Durasi</dt><dd data-estimate-duration></dd></div>
                    </dl>
                    <div class="estimate-tariffs" data-estimate-tariffs></div>
                    <p class="estimate-subtotal"><span>Subtotal sewa</span><strong data-estimate-subtotal></strong></p>
                    <p class="estimate-total"><span>Total estimasi biaya sewa</span><strong data-estimate-total></strong></p>
                    <p class="estimate-note">Deposit atau biaya tambahan, jika berlaku, akan dikonfirmasi Admin dan tidak termasuk estimasi sewa ini.</p>
                </div>
                <p class="estimate-error" data-estimate-error role="alert" hidden></p>
                <a class="button button-outline-dark" data-estimate-whatsapp href="{{ $businessWhatsappUrl }}" target="_blank" rel="noopener" hidden>Hubungi Admin</a>
            </section>
            <div class="notice"><strong>Perlu diketahui</strong><p>Pengajuan menahan tanggal sementara maksimal 24 jam, tetapi kendaraan belum dikonfirmasi. Admin akan mengecek ketersediaan dan menghubungi Anda melalui WhatsApp secara manual.</p></div>
            <a class="text-link" href="{{ route('terms') }}">Baca syarat &amp; ketentuan →</a>
        </aside>
    </div></section>
@endsection
