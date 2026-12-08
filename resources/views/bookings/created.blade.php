@extends('layouts.app')

@section('title', 'Booking Diterima')

@section('content')
    <section class="page-hero"><div class="container"><p class="eyebrow">PERMINTAAN TERCATAT</p><h1>Terima kasih, {{ $booking->customer_name }}.</h1><p>Pengajuan Anda menahan tanggal sementara maksimal 24 jam. Kendaraan belum dikonfirmasi dan masih menunggu pemeriksaan admin.</p></div></section>
    <section class="section"><div class="container confirmation-card">
        <p>Kode booking</p><strong class="booking-reference">{{ $booking->reference }}</strong>
        @include('bookings.partials.pricing-summary', ['booking' => $booking])
        <p>Simpan kode booking dan token akses privat ini. Token hanya ditampilkan pada sesi ini dan diperlukan untuk melihat data booking.</p>
        <label for="tracking-token">Token pelacakan privat</label><input id="tracking-token" class="token-field" type="text" value="{{ $trackingToken }}" readonly>
        <form method="post" action="{{ route('bookings.track') }}" class="tracking-inline">@csrf<input type="hidden" name="reference" value="{{ $booking->reference }}"><input type="hidden" name="tracking_token" value="{{ $trackingToken }}"><button class="button button-gold" type="submit">Lihat status booking</button></form>
        <p>Admin akan memeriksa ketersediaan dan menghubungi WhatsApp {{ $booking->customer_whatsapp }} secara manual untuk konfirmasi lanjutan.</p>
    </div></section>
@endsection
