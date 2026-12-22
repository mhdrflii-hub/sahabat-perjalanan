@extends('layouts.app')

@section('title', 'Syarat dan Ketentuan')

@section('content')
    <section class="page-hero"><div class="container"><p class="eyebrow">INFORMASI PENYEWAAN</p><h1>Syarat &amp; Ketentuan</h1><p>Ketentuan penyewaan berdasarkan informasi resmi Sahabat Perjalanan.</p></div></section>
    <section class="section"><div class="container terms-layout">
        @foreach (['rental' => 'Ketentuan penyewaan', 'self_drive' => 'Persyaratan lepas kunci', 'with_driver' => 'Layanan Dengan Driver'] as $category => $heading)
            @if ($rentalRequirements->get($category, collect())->isNotEmpty())
                <article class="terms-block"><span>{{ str_pad((string) ($loop->index + 1), 2, '0', STR_PAD_LEFT) }}</span><div><h2>{{ $heading }}</h2><ul>
                    @foreach ($rentalRequirements->get($category) as $requirement)<li><strong>{{ $requirement->title }}:</strong> {{ $requirement->content }}</li>@endforeach
                </ul></div></article>
            @endif
        @endforeach
        <aside class="notice"><strong>Sebelum konfirmasi booking</strong><p>Pastikan persyaratan lepas kunci di atas dapat dipenuhi. Klarifikasi persyaratan dan ketersediaan kendaraan langsung kepada admin sebelum pemesanan dikonfirmasi.</p><a class="button button-dark" href="{{ $businessWhatsappUrl }}" target="_blank" rel="noopener">Hubungi {{ $businessSettings['whatsapp'] ?? config('business.whatsapp') }}</a></aside>
    </div></section>
@endsection
