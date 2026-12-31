@extends('layouts.app')

@section('title', 'Kebijakan Privasi')

@section('content')
    <section class="page-hero"><div class="container"><p class="eyebrow">INFORMASI PRIVASI</p><h1>Kebijakan Privasi</h1><p>Informasi tentang data yang digunakan untuk menangani permintaan sewa Sahabat Perjalanan.</p></div></section>
    <section class="section"><div class="container terms-layout">
        <article class="terms-block"><span>01</span><div><h2>Data yang Anda berikan</h2><p>Ketika mengajukan booking, Anda memberikan nama, nomor WhatsApp, tanggal dan lokasi perjalanan, serta catatan tambahan. Alamat email dan akun Instagram/TikTok bersifat opsional. Kontak darurat keluarga (nama, hubungan, dan nomor WhatsApp/HP) wajib diisi saat booking dan digunakan untuk verifikasi serta keadaan darurat selama penyewaan. Untuk keperluan administrasi sewa, admin dapat menyimpan dokumen identitas penyewa berupa KTP, SIM, dan KK yang Anda serahkan; dokumen tersebut bersifat privat dan hanya dapat diakses admin yang login.</p></div></article>
        <article class="terms-block"><span>02</span><div><h2>Penggunaan data</h2><p>Data tersebut digunakan untuk memeriksa ketersediaan kendaraan, menindaklanjuti permintaan booking, dan menghubungi Anda terkait proses pemesanan.</p></div></article>
        <article class="terms-block"><span>03</span><div><h2>Akses dan penyimpanan</h2><p>Informasi booking tersedia bagi admin yang berwenang untuk mengelola layanan. Data disimpan dalam sistem operasional Sahabat Perjalanan selama diperlukan untuk penanganan booking dan administrasi terkait.</p></div></article>
        <article class="terms-block"><span>04</span><div><h2>Notifikasi browser admin</h2><p>Admin dapat memilih menerima notifikasi browser pada perangkatnya. Endpoint dan kunci subscription disimpan terenkripsi. Isi notifikasi booking hanya berupa pemberitahuan umum dan tidak memuat data pelanggan; pengiriman diproses oleh layanan push browser terkait. Perangkat dapat dihapus dari pengaturan notifikasi admin.</p></div></article>
        <article class="terms-block"><span>05</span><div><h2>Permintaan terkait data</h2><p>Untuk pertanyaan atau permintaan terkait informasi booking Anda, hubungi admin melalui <a href="{{ $businessWhatsappUrl }}">WhatsApp resmi Sahabat Perjalanan</a>.</p></div></article>
    </div></section>
@endsection
