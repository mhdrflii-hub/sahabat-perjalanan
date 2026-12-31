@extends('layouts.app')

@section('title', 'Sesi Kedaluwarsa')

@section('content')
<section class="mx-auto max-w-3xl px-4 py-20 text-center sm:px-6 lg:px-8">
    <p class="text-6xl font-black text-brand-700">419</p>
    <h1 class="mt-4 text-3xl font-black text-slate-950">Sesi halaman kedaluwarsa</h1>
    <p class="mx-auto mt-3 max-w-xl text-slate-600">Maaf, halaman ini sudah terlalu lama terbuka sehingga pengiriman formulir tidak dapat diproses demi keamanan. Silakan kembali, muat ulang halaman, lalu kirim kembali. Bila isian formulir hilang, mohon isi kembali.</p>
    <div class="mt-8 flex flex-wrap justify-center gap-3">
        <a href="{{ route('home') }}" class="error-primary-button rounded-xl bg-brand-700 px-5 py-3 font-black hover:bg-brand-800">Kembali ke Beranda</a>
        <a href="{{ route('vehicles.index') }}" class="error-secondary-button rounded-xl bg-white px-5 py-3 font-black ring-1 ring-slate-300 hover:bg-slate-50">Lihat Armada</a>
    </div>
</section>
@endsection
