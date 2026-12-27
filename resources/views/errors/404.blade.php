@extends('layouts.app')

@section('title', 'Halaman Tidak Ditemukan - Sahabat Perjalanan')

@section('content')
<section class="mx-auto max-w-3xl px-4 py-20 text-center sm:px-6 lg:px-8">
    <p class="text-6xl font-black text-brand-700">404</p>
    <h1 class="mt-4 text-3xl font-black text-slate-950">Halaman tidak ditemukan</h1>
    <p class="mx-auto mt-3 max-w-xl text-slate-600">Maaf, halaman yang Anda cari tidak tersedia atau alamatnya keliru. Silakan kembali ke beranda atau lacak booking Anda.</p>
    <div class="mt-8 flex flex-wrap justify-center gap-3">
        <a href="{{ route('home') }}" class="rounded-xl bg-brand-700 px-5 py-3 font-black text-white hover:bg-brand-800">Kembali ke Beranda</a>
        <a href="{{ route('booking.track') }}" class="rounded-xl bg-white px-5 py-3 font-black text-brand-800 ring-1 ring-slate-300 hover:bg-slate-50">Lacak Booking</a>
    </div>
</section>
@endsection
