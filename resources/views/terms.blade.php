@extends('layouts.app')

@section('title', 'Syarat dan Ketentuan')

@section('content')
    <section class="page-hero"><div class="container"><p class="eyebrow">INFORMASI PENYEWAAN</p><h1>Syarat &amp; Ketentuan</h1><p>Ketentuan penyewaan berdasarkan informasi resmi Sahabat Perjalanan.</p></div></section>
    <section class="section"><div class="container terms-layout">
        <article class="terms-block"><span>01</span><div><h2>Ketentuan penyewaan</h2><ul>
            <li>Hitungan per hari dimulai pukul 00.00 hingga pukul 24.00 di tanggal yang sama.</li>
            <li>Durasi sewa bisa diperpanjang sesuai kebutuhan.</li>
            <li>Mobil dikembalikan dengan keadaan yang sama ketika pengambilan (tidak ada kerusakan tambahan).</li>
        </ul></div></article>
        <article class="terms-block"><span>02</span><div><h2>Persyaratan lepas kunci</h2><ul>
            <li>Foto asli KTP, SIM A, dan Kartu Keluarga.</li>
            <li>Deposit jaminan sewa dalam/luar kota Rp2.000.000 atau dengan motor, STNK, kunci, dan KTP.</li>
            <li>Alamat KTP sesuai dengan alamat rumah.</li>
        </ul></div></article>
        <aside class="notice"><strong>Sebelum konfirmasi booking</strong><p>Pastikan persyaratan lepas kunci di atas dapat dipenuhi. Klarifikasi persyaratan dan ketersediaan kendaraan langsung kepada admin sebelum pemesanan dikonfirmasi.</p><a class="button button-dark" href="{{ $businessWhatsappUrl }}" target="_blank" rel="noopener">Hubungi {{ $businessSettings['whatsapp'] ?? config('business.whatsapp') }}</a></aside>
    </div></section>
@endsection
