@extends('layouts.app')

@section('title', 'Permintaan Booking Berhasil')
@section('robots', 'noindex,nofollow')

@section('content')
    @php
        $serviceLabel = $booking->service_type === 'with_driver' ? 'Dengan Driver' : 'Lepas kunci';
        $durationDays = $booking->durationDays();
        $effectiveStatus = $booking->effectiveStatus();
        [$heroEyebrow, $heroTitle, $heroText] = match ($effectiveStatus) {
            \App\Enums\BookingStatus::Confirmed => ['BOOKING DIKONFIRMASI', 'Booking Anda Dikonfirmasi!', 'Admin telah mengonfirmasi ketersediaan kendaraan. Pembayaran dilakukan di tempat saat serah terima, kecuali admin menyampaikan lain melalui WhatsApp.'],
            \App\Enums\BookingStatus::Ongoing => ['SEWA BERLANGSUNG', 'Sewa Sedang Berlangsung', 'Kendaraan sedang dalam masa sewa Anda. Hubungi admin bila perlu perpanjangan atau bantuan.'],
            \App\Enums\BookingStatus::Completed => ['SEWA SELESAI', 'Sewa Telah Selesai', 'Terima kasih telah menggunakan layanan Sahabat Perjalanan.'],
            \App\Enums\BookingStatus::Rejected => ['BOOKING DITOLAK', 'Booking Tidak Dapat Diproses', 'Mohon maaf, permintaan booking ini ditolak admin. Hubungi admin untuk pilihan kendaraan atau tanggal lain.'],
            \App\Enums\BookingStatus::Cancelled => ['BOOKING DIBATALKAN', 'Booking Dibatalkan', 'Booking ini sudah dibatalkan dan tanggalnya tidak lagi ditahan.'],
            \App\Enums\BookingStatus::Expired => ['BOOKING KEDALUWARSA', 'Masa Penahanan Berakhir', 'Batas penahanan tanggal booking ini sudah lewat. Silakan ajukan booking baru atau hubungi admin.'],
            default => ['PERMINTAAN TERCATAT', 'Permintaan Booking Berhasil Dikirim!', 'Terima kasih telah memilih Sahabat Perjalanan. Permintaan booking Anda telah kami terima. Admin kami akan segera menghubungi Anda melalui WhatsApp untuk mengonfirmasi ketersediaan kendaraan dan melanjutkan proses pemesanan.'],
        };
        $whatsappMessage = "Halo Sahabat Perjalanan, saya telah mengajukan booking dengan detail berikut:\n\n"
            ."Nomor Booking: {$booking->reference}\n"
            ."Kendaraan: {$booking->car->name}\n"
            ."Layanan: {$serviceLabel}\n"
            ."Tanggal Pengambilan: {$booking->pickup_date->format('d/m/Y')}\n"
            ."Tanggal Pengembalian: {$booking->return_date->format('d/m/Y')}\n\n"
            ."Mohon konfirmasi ketersediaan kendaraan. Terima kasih.";
    @endphp
    <section class="page-hero"><div class="container"><p class="eyebrow">{{ $heroEyebrow }}</p><h1>{{ $heroTitle }}</h1><p>{{ $heroText }}</p></div></section>
    <section class="section"><div class="container confirmation-card">
        <p>Nomor booking</p><strong class="booking-reference">{{ $booking->reference }}</strong>
        <div class="confirmation-details">
            <p>Kendaraan <strong>{{ $booking->car->name }}</strong></p>
            <p>Jenis layanan <strong>{{ $serviceLabel }}</strong></p>
            <p>Tanggal pengambilan <strong>{{ $booking->pickup_date->format('d/m/Y') }}</strong></p>
            <p>Tanggal pengembalian <strong>{{ $booking->return_date->format('d/m/Y') }}</strong></p>
            <p>Durasi sewa <strong>{{ $durationDays }} hari</strong></p>
            <p>Status booking <strong>{{ $booking->customerStatusLabel() }}</strong></p>
            <p>Status pembayaran <strong>{{ $booking->customerPaymentStatusLabel() }}</strong></p>
        </div>
        @include('bookings.partials.pricing-summary', ['booking' => $booking])
        @if ($booking->hasActiveHold())
            <p>Pengajuan booking belum merupakan konfirmasi sewa. Tanggal ditahan sementara sampai <strong>{{ $booking->expires_at->format('d/m/Y H:i') }} WIB</strong> sesuai ketentuan yang berlaku.</p>
        @endif
        <div class="confirmation-actions">
            <a class="button button-gold" href="{{ $businessWhatsappUrl }}?text={{ rawurlencode($whatsappMessage) }}" target="_blank" rel="noopener">Hubungi Admin via WhatsApp</a>
            <a class="button button-outline-dark" href="{{ route('home') }}">Kembali ke Beranda</a>
                    <a href="{{ route('booking.track') }}" class="rounded-xl bg-white px-5 py-3 font-bold text-brand-800 ring-1 ring-slate-300 hover:bg-slate-50">Lacak Booking</a>
        </div>
    </div></section>
@endsection
