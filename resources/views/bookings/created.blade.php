@extends('layouts.app')

@section('title', 'Permintaan Booking Berhasil')
@section('robots', 'noindex,nofollow')

@section('content')
    @php
        $serviceLabel = $booking->service_type === 'with_driver' ? 'Dengan Driver' : 'Lepas kunci';
        $durationDays = $booking->pricing_snapshot['duration_days'] ?? 1;
        $whatsappMessage = "Halo Sahabat Perjalanan, saya telah mengajukan booking dengan detail berikut:\n\n"
            ."Nomor Booking: {$booking->reference}\n"
            ."Kendaraan: {$booking->car->name}\n"
            ."Layanan: {$serviceLabel}\n"
            ."Tanggal Pengambilan: {$booking->pickup_date->format('d/m/Y')}\n"
            ."Tanggal Pengembalian: {$booking->return_date->format('d/m/Y')}\n\n"
            ."Mohon konfirmasi ketersediaan kendaraan. Terima kasih.";
    @endphp
    <section class="page-hero"><div class="container"><p class="eyebrow">PERMINTAAN TERCATAT</p><h1>Permintaan Booking Berhasil Dikirim!</h1><p>Terima kasih telah memilih Sahabat Perjalanan. Permintaan booking Anda telah kami terima. Admin kami akan segera menghubungi Anda melalui WhatsApp untuk mengonfirmasi ketersediaan kendaraan dan melanjutkan proses pemesanan.</p></div></section>
    <section class="section"><div class="container confirmation-card">
        <p>Nomor booking</p><strong class="booking-reference">{{ $booking->reference }}</strong>
        <div class="confirmation-details">
            <p>Kendaraan <strong>{{ $booking->car->name }}</strong></p>
            <p>Jenis layanan <strong>{{ $serviceLabel }}</strong></p>
            <p>Tanggal pengambilan <strong>{{ $booking->pickup_date->format('d/m/Y') }}</strong></p>
            <p>Tanggal pengembalian <strong>{{ $booking->return_date->format('d/m/Y') }}</strong></p>
            <p>Durasi sewa <strong>{{ $durationDays }} hari</strong></p>
            <p>Status <strong>{{ $booking->status->customerLabel() }}</strong></p>
        </div>
        @include('bookings.partials.pricing-summary', ['booking' => $booking])
        <p>Pengajuan booking belum merupakan konfirmasi sewa. Tanggal akan ditahan sementara maksimal 24 jam sesuai ketentuan yang berlaku.</p>
        <div class="confirmation-actions">
            <a class="button button-gold" href="{{ $businessWhatsappUrl }}?text={{ rawurlencode($whatsappMessage) }}" target="_blank" rel="noopener">Hubungi Admin via WhatsApp</a>
            <a class="button button-outline-dark" href="{{ route('home') }}">Kembali ke Beranda</a>
                    <a href="{{ route('booking.track') }}" class="rounded-xl bg-white px-5 py-3 font-bold text-brand-800 ring-1 ring-slate-300 hover:bg-slate-50">Lacak Booking</a>
        </div>
    </div></section>
@endsection
