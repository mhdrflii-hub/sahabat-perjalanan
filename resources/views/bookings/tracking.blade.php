@extends('layouts.app')

@section('title', 'Status Booking '.$booking->reference)

@section('content')
    <section class="page-hero"><div class="container"><p class="eyebrow">STATUS BOOKING · {{ $booking->reference }}</p><h1>{{ $booking->status->label() }}</h1><p>Permintaan rental {{ $booking->car->name }} untuk {{ $booking->pickup_date->format('d/m/Y') }} sampai {{ $booking->return_date->format('d/m/Y') }}.</p></div></section>
    <section class="section"><div class="container confirmation-card">
        <div class="tracking-details"><p>Nama penyewa<strong>{{ $booking->customer_name }}</strong></p><p>Jenis layanan<strong>{{ $booking->service_type === 'self_drive' ? 'Lepas kunci' : 'Dengan sopir' }}</strong></p><p>WhatsApp<strong>{{ $booking->customer_whatsapp }}</strong></p></div>
        @include('bookings.partials.pricing-summary', ['booking' => $booking])
        <p>Harga ini merupakan snapshot saat booking dibuat. Status awal permintaan adalah menunggu pemeriksaan admin; jangan melakukan pembayaran sebelum menerima instruksi admin.</p>
        @if ($booking->admin_note)<div class="notice"><strong>Catatan admin</strong><p>{{ $booking->admin_note }}</p></div>@endif
        @if ($booking->status->value === 'awaiting_payment')
            <div class="notice"><strong>Transfer bank manual</strong>
                @if (($businessSettings['bank_name'] ?? '') && ($businessSettings['bank_account_number'] ?? '') && ($businessSettings['bank_account_holder'] ?? ''))
                    <p>{{ $businessSettings['bank_name'] }} · {{ $businessSettings['bank_account_number'] }} · {{ $businessSettings['bank_account_holder'] }}</p>
                @else
                    <p>Informasi nomor rekening belum dikonfirmasi untuk ditampilkan di website. Hubungi admin melalui WhatsApp {{ $businessSettings['whatsapp'] ?? config('business.whatsapp') }} untuk meminta detail rekening dan instruksi transfer.</p>
                @endif
            </div>
            <form method="post" action="{{ route('payments.store', $booking->reference) }}" enctype="multipart/form-data" class="payment-upload-form">
                @csrf
                <input type="hidden" name="tracking_token" value="{{ request('tracking_token') }}">
                <label for="proof">Unggah bukti transfer (JPG, PNG, atau WebP, maks. 5 MB)</label>
                <input id="proof" name="proof" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required>
                @error('proof')<span class="field-error">{{ $message }}</span>@enderror
                <button class="button button-gold" type="submit">Kirim bukti pembayaran</button>
            </form>
        @endif
        @foreach ($booking->payments as $payment)
            <div class="notice"><strong>Status pembayaran: {{ $payment->status->label() }}</strong>
                @if ($payment->admin_note)<p>Catatan admin: {{ $payment->admin_note }}</p>@endif
            </div>
        @endforeach
    </div></section>
@endsection
