@extends('layouts.app')

@section('title', 'Layanan Rental Mobil')

@section('content')
    <section class="page-hero"><div class="container"><p class="eyebrow">LAYANAN KAMI</p><h1>Perjalanan Anda,<br>pilihan Anda.</h1><p>Pilih layanan yang sesuai dengan kebutuhan perjalanan bersama Sahabat Perjalanan.</p></div></section>
    <section class="section"><div class="container service-grid">
        <article class="service-card"><span class="service-number">01</span><p class="eyebrow">KENDALI DI TANGAN ANDA</p><h2>Rental lepas kunci</h2><p>Sewa mobil tanpa Driver. Tarif resmi tersedia untuk harian, mingguan, dan bulanan pada daftar armada.</p><a class="text-link" href="{{ route('vehicles.index') }}">Lihat daftar harga →</a></article>
        <article class="service-card"><span class="service-number">02</span><p class="eyebrow">PERJALANAN DENGAN DRIVER</p><h2>Rental dengan Driver</h2><p>Layanan dengan Driver dapat ditanyakan kepada admin. Tarif layanan dengan Driver belum tersedia dalam daftar harga resmi.</p><a class="text-link" href="{{ $businessWhatsappUrl }}" target="_blank" rel="noopener">Hubungi Admin →</a></article>
    </div></section>
    <section class="section section-soft"><div class="container"><p class="eyebrow">ALAMAT OPERASIONAL</p><h2>Temukan Sahabat Perjalanan</h2><p>{{ $businessSettings['business_address'] ?? config('business.address') }}</p><p>WhatsApp: <a href="{{ $businessWhatsappUrl }}" target="_blank" rel="noopener">{{ $businessSettings['whatsapp'] ?? config('business.whatsapp') }}</a></p></div></section>
@endsection
