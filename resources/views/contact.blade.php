@extends('layouts.app')

@section('title', 'Kontak')

@section('content')
    <section class="page-hero"><div class="container"><p class="eyebrow">KAMI SIAP MEMBANTU</p><h1>Hubungi Sahabat<br>Perjalanan.</h1><p>Tanyakan ketersediaan kendaraan, persyaratan sewa, dan informasi tarif layanan dengan sopir kepada admin.</p></div></section>
    <section class="section"><div class="container contact-grid">
        <article class="contact-card"><p class="eyebrow">WHATSAPP RESMI</p><h2>{{ $businessSettings['whatsapp'] ?? config('business.whatsapp') }}</h2><p>Untuk informasi dan konfirmasi ketersediaan kendaraan.</p><a class="button button-gold" href="{{ $businessWhatsappUrl }}" target="_blank" rel="noopener">Chat Admin</a></article>
        <article class="contact-card"><p class="eyebrow">ALAMAT OPERASIONAL</p><h2>Sawangan Baru, Depok</h2><p>{{ $businessSettings['business_address'] ?? config('business.address') }}</p><p>Email: {{ ($businessSettings['business_email'] ?? null) ?: 'Belum dikonfirmasi' }}<br>Jam operasional: {{ ($businessSettings['business_hours'] ?? null) ?: 'Belum dikonfirmasi' }}</p></article>
    </div></section>
@endsection
