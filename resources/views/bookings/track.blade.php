@extends('layouts.app')

@section('title', 'Lacak Booking')
@section('description', 'Lihat kembali status booking rental mobil Sahabat Perjalanan dengan nomor booking dan nomor WhatsApp Anda.')

@section('content')
<section class="mx-auto max-w-3xl px-4 py-14 sm:px-6 lg:px-8">
    <div class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-200 sm:p-8">
        <p class="text-sm font-bold uppercase tracking-[0.2em] text-brand-700">Lacak Booking</p>
        <h1 class="mt-2 text-3xl font-black text-slate-950">Lihat kembali order Anda</h1>
        <p class="mt-3 text-slate-600">Masukkan nomor booking dan nomor WhatsApp yang dipakai saat booking.</p>

        @if ($errors->any() || session('track_error'))
            <div id="track-form-errors" tabindex="-1" role="alert" data-form-errors class="form-error mt-6 rounded-2xl bg-red-50 px-4 py-3 font-semibold text-red-700 ring-1 ring-red-200">
                @if (session('track_error'))<p>{{ session('track_error') }}</p>@endif
                @if ($errors->any())<p>Periksa kembali informasi berikut:</p><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
            </div>
        @endif

        <form method="POST" action="{{ route('booking.track.lookup') }}" class="mt-6 grid gap-4 sm:grid-cols-2">
            @csrf
            <div>
                <label for="reference" class="font-bold text-slate-800">Nomor booking *</label>
                <input id="reference" name="reference" value="{{ old('reference') }}" required maxlength="50" placeholder="Contoh: SP-20261231-001-AB12" @if ($errors->has('reference') || session('track_error')) aria-invalid="true" aria-describedby="reference-error" @endif class="mt-2 w-full rounded-xl border px-4 py-3 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-100 {{ $errors->has('reference') || session('track_error') ? 'border-red-500' : 'border-slate-300' }}">@error('reference')<p class="field-error" id="reference-error" role="alert">{{ $message }}</p>@elseif (session('track_error'))<p class="field-error" id="reference-error" role="alert">Periksa nomor booking yang Anda masukkan.</p>@enderror
            </div>
            <div>
                <label for="whatsapp" class="font-bold text-slate-800">Nomor WhatsApp *</label>
                <input id="whatsapp" name="whatsapp" value="{{ old('whatsapp') }}" type="tel" inputmode="tel" autocomplete="tel" required maxlength="30" placeholder="Contoh: 08xxxxxxxxxx" @if ($errors->has('whatsapp') || session('track_error')) aria-invalid="true" aria-describedby="whatsapp-error" @endif class="mt-2 w-full rounded-xl border px-4 py-3 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-brand-100 {{ $errors->has('whatsapp') || session('track_error') ? 'border-red-500' : 'border-slate-300' }}">@error('whatsapp')<p class="field-error" id="whatsapp-error" role="alert">{{ $message }}</p>@elseif (session('track_error'))<p class="field-error" id="whatsapp-error" role="alert">Periksa nomor WhatsApp yang dipakai saat booking.</p>@enderror
            </div>
            <button class="rounded-xl bg-deep-navy px-5 py-3 font-black text-white hover:bg-midnight-navy sm:col-span-2">Lacak Booking</button>
        </form>

        @isset($booking)
            @if ($booking)
            <div class="mt-8 rounded-3xl bg-slate-50 p-6 ring-1 ring-slate-200">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-sm font-bold uppercase tracking-wider text-slate-500">Nomor booking</p>
                        <p class="text-2xl font-black text-slate-950">{{ $booking->reference }}</p>
                    </div>
                    <span class="rounded-full bg-brand-50 px-4 py-2 font-black text-brand-800 ring-1 ring-brand-100">{{ $booking->customerStatusLabel() }}</span>
                </div>
                <dl class="mt-6 grid gap-4 text-slate-700 sm:grid-cols-2">
                    <div><dt class="font-bold text-slate-500">Mobil</dt><dd class="font-black text-slate-950">{{ $booking->car?->name ?? '-' }}</dd></div>
                    <div><dt class="font-bold text-slate-500">Layanan</dt><dd>{{ $booking->service_type === 'with_driver' ? 'Dengan Driver' : 'Lepas Kunci' }}</dd></div>
                    <div><dt class="font-bold text-slate-500">Tanggal pengambilan</dt><dd>{{ $booking->pickup_date->format('d/m/Y') }}</dd></div>
                    <div><dt class="font-bold text-slate-500">Tanggal pengembalian</dt><dd>{{ $booking->return_date->format('d/m/Y') }}</dd></div>
                    <div><dt class="font-bold text-slate-500">Durasi</dt><dd>{{ $booking->durationDays() }} hari</dd></div>
                    <div><dt class="font-bold text-slate-500">Status booking</dt><dd>{{ $booking->customerStatusLabel() }}</dd></div>
                    <div><dt class="font-bold text-slate-500">Status pembayaran</dt><dd>{{ $booking->customerPaymentStatusLabel() }}</dd></div>
                    @if ($booking->hasActiveHold())
                        <div><dt class="font-bold text-slate-500">Batas penahanan tanggal</dt><dd>{{ $booking->expires_at->format('d/m/Y H:i') }} WIB</dd></div>
                    @endif
                </dl>
                @include('bookings.partials.pricing-summary', ['booking' => $booking])
                <a href="{{ $businessWhatsappUrl }}?text={{ urlencode('Halo Admin Sahabat Perjalanan, saya ingin menanyakan booking '.$booking->reference.'.') }}" target="_blank" rel="noopener" class="mt-6 inline-flex rounded-xl bg-emerald-600 px-5 py-3 font-black text-white hover:bg-emerald-700">WhatsApp Admin</a>
            </div>
            @endif
        @endisset
    </div>
</section>
@endsection
