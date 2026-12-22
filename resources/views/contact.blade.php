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
@endsection
