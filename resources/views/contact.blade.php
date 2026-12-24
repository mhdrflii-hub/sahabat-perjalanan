@extends('layouts.app')

@section('title', 'Kontak')

@section('content')
    <section class="page-hero"><div class="container"><p class="eyebrow">KAMI SIAP MEMBANTU</p><h1>Hubungi Sahabat<br>Perjalanan.</h1><p>Tanyakan ketersediaan kendaraan, persyaratan sewa, dan informasi tarif layanan dengan Driver kepada admin.</p></div></section>
    <section class="section"><div class="container contact-grid">
        <article class="contact-card"><p class="eyebrow">WHATSAPP RESMI</p><h2>{{ $businessSettings['whatsapp'] ?? config('business.whatsapp') }}</h2><p>Untuk informasi dan konfirmasi ketersediaan kendaraan.</p><a class="button button-gold" href="{{ $businessWhatsappUrl }}" target="_blank" rel="noopener">Chat Admin</a></article>
        <article class="contact-card"><p class="eyebrow">INFORMASI BISNIS</p>
            @if (($businessSettings['business_address'] ?? config('business.address')) !== '')
                <h2>Alamat operasional</h2><p>{{ $businessSettings['business_address'] ?? config('business.address') }}</p>
            @endif
            @if (! empty($businessSettings['business_email']))
                <p>Email: <a href="mailto:{{ $businessSettings['business_email'] }}">{{ $businessSettings['business_email'] }}</a></p>
            @endif
            @if (! empty($businessSettings['business_hours']))
                <p>Jam operasional: {{ $businessSettings['business_hours'] }}</p>
            @endif
        </article>
    </div></section>
        @php($businessAddress = $businessSettings['business_address'] ?? config('business.address'))
        @if ($businessAddress !== '')
        <section class="section"><div class="container">
            <p class="eyebrow">LOKASI KAMI</p>
            <h2>Temukan Sahabat Perjalanan di Google Maps</h2>
            <p>{{ $businessAddress }}</p>
            <iframe title="Peta lokasi Sahabat Perjalanan" src="https://www.google.com/maps?q={{ urlencode($businessAddress) }}&output=embed" width="100%" height="420" style="border:0" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
            <p><a class="button button-gold" href="https://www.google.com/maps/search/?api=1&query={{ urlencode($businessAddress) }}" target="_blank" rel="noopener">Buka di Google Maps</a></p>
        </div></section>
        @endif
@endsection
