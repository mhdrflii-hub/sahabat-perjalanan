@extends('layouts.app')

@section('title', $car->name)

@section('content')
    @php
        $isAlphard = $car->slug === 'alphard-g';
        $localImagePath = config('vehicle-images.vehicles.'.$car->slug);
        $galleryImages = $car->images->map(fn ($image) => [
            'src' => Storage::disk('public')->url($image->image_path),
            'alt' => $image->alt_text ?: $car->name,
            'fallback' => $localImagePath ? asset($localImagePath) : null,
        ])->all();

        if ($galleryImages === [] && $localImagePath) {
            $galleryImages[] = [
                'src' => asset($localImagePath),
                'alt' => $car->name,
                'fallback' => null,
            ];
        }

        $mainImage = $galleryImages[0] ?? null;
    @endphp

    <section class="detail-hero">
        <div class="container">
            <p class="breadcrumb"><a href="{{ route('vehicles.index') }}">Armada</a> / {{ $car->name }}</p>
            <div class="detail-grid">
                <div class="vehicle-detail-gallery" @if (count($galleryImages) > 1) data-vehicle-gallery @endif>
                    <div class="vehicle-gallery-main{{ $isAlphard ? ' vehicle-gallery-main-alphard' : '' }}">
                        <div class="vehicle-art vehicle-art-large vehicle-art-placeholder" data-image-placeholder @if ($mainImage) hidden @endif role="img" aria-label="{{ $car->name }} — foto kendaraan belum tersedia"><span>Foto kendaraan belum tersedia</span><b>SP</b></div>
                        @if ($mainImage)
                            <img
                                class="vehicle-gallery-image"
                                src="{{ $mainImage['src'] }}"
                                alt="{{ $mainImage['alt'] }}"
                                width="1448"
                                height="1086"
                                fetchpriority="high"
                                loading="eager"
                                decoding="async"
                                data-vehicle-image
                                @if ($mainImage['fallback']) data-fallback-src="{{ $mainImage['fallback'] }}" @endif
                                @if (count($galleryImages) > 1) data-gallery-main @endif
                            >
                        @endif
                    </div>
                    @if (count($galleryImages) > 1)
                        <div class="vehicle-gallery-thumbnails" aria-label="Pilih gambar {{ $car->name }}">
                            @foreach ($galleryImages as $index => $image)
                                <button
                                    class="vehicle-gallery-thumbnail"
                                    type="button"
                                    aria-label="Tampilkan gambar {{ $index + 1 }}: {{ $car->name }}"
                                    aria-pressed="{{ $index === 0 ? 'true' : 'false' }}"
                                    data-gallery-thumbnail
                                    data-gallery-src="{{ $image['src'] }}"
                                    data-gallery-alt="{{ $image['alt'] }}"
                                    data-gallery-fallback="{{ $image['fallback'] }}"
                                >
                                    <img src="{{ $image['src'] }}" alt="" width="120" height="90" loading="lazy" decoding="async" data-vehicle-image data-gallery-thumbnail-image @if ($image['fallback']) data-fallback-src="{{ $image['fallback'] }}" @endif>
                                </button>
                            @endforeach
                        </div>
                        <p class="gallery-note">Foto armada dapat diperbarui melalui admin.</p>
                    @endif
                </div>
                <div class="detail-copy">
                    <p class="eyebrow">TARIF BERDASARKAN LAYANAN</p>
                    <h1>{{ $car->name }}</h1>
                    <p>Tarif ditampilkan terpisah untuk layanan lepas kunci dan dengan Driver. Durasi yang dapat dipesan mengikuti tarif yang tersedia.</p>
                    @if ($car->description)
                        <p>{{ $car->description }}</p>
                    @elseif (! $car->category && ! $car->make && ! $car->model && ! $car->year && ! $car->transmission && ! $car->fuel_type && ! $car->passenger_capacity && ! $car->luggage_capacity)
                        <p>Informasi teknis kendaraan ini belum tersedia. Hubungi admin untuk memastikan detail kendaraan dan ketersediaan sesuai tanggal perjalanan Anda.</p>
                    @endif
                    @if ($car->category || $car->make || $car->model || $car->year || $car->transmission || $car->fuel_type || $car->passenger_capacity || $car->luggage_capacity)
                        <div class="spec-list">
                            @if ($car->category)<span>Kategori<strong>{{ $car->category->name }}</strong></span>@endif
                            @if ($car->make)<span>Merek <strong>{{ $car->make }}</strong></span>@endif
                            @if ($car->model)<span>Tipe <strong>{{ $car->model }}</strong></span>@endif
                            @if ($car->year)<span>Tahun <strong>{{ $car->year }}</strong></span>@endif
                            @if ($car->passenger_capacity)<span>Kapasitas Kursi <strong>{{ $car->passenger_capacity }} Kursi</strong></span>@endif
                            @if ($car->fuel_type)<span>Jenis Bahan Bakar <strong>{{ $car->fuel_type }}</strong></span>@endif
                            @if ($car->transmission)<span>Transmisi <strong>{{ $car->transmission }}</strong></span>@endif
                            @if ($car->luggage_capacity)<span>Bagasi <strong>{{ $car->luggage_capacity }}</strong></span>@endif
                        </div>
                    @endif
                    @if ($car->features)<ul class="vehicle-features">@foreach ($car->features as $feature)<li>{{ $feature }}</li>@endforeach</ul>@endif
                    @include('vehicles.partials.pricing-options', ['pricing' => $car->pricing])
                    @if (($car->pricing?->daily_price ?? 0) <= 0 && ($car->pricing?->weekly_price ?? 0) <= 0 && ($car->pricing?->monthly_price ?? 0) > 0)
                        <p class="data-note">Booking online kendaraan ini khusus kelipatan 30 hari. Untuk durasi lain, hubungi admin.</p>
                    @endif
                    <div class="detail-actions">
                        @if ($availableBookingServices !== [])
                            <a class="button button-outline-dark" href="{{ route('bookings.create', $car) }}">Booking Sekarang</a>
                        @endif
                        <a class="button button-gold" href="{{ $businessWhatsappUrl }}?text={{ rawurlencode('Halo Sahabat Perjalanan, saya ingin bertanya tentang ' . $car->name . '.') }}" target="_blank" rel="noopener">{{ $availableBookingServices !== [] ? 'Tanya via WhatsApp' : 'Hubungi Admin untuk Informasi Harga' }}</a>
                    </div>
                    @if ($availableBookingServices !== [])<p class="data-note detail-availability-note">Pengajuan booking menahan tanggal sementara maksimal 24 jam, tetapi kendaraan belum dikonfirmasi. Admin akan memeriksa ketersediaan dan menghubungi Anda melalui WhatsApp secara manual.</p>@endif
                </div>
            </div>
        </div>
    </section>
    @if (in_array('self_drive', $availableBookingServices, true))
        <section class="section">
            <div class="container requirements-card">
                <div><p class="eyebrow">PERSYARATAN LEPAS KUNCI</p><h2>Siapkan persyaratan berikut</h2></div>
                <ol>
                    @foreach ($rentalRequirements->get('self_drive', collect()) as $requirement)
                        <li><strong>{{ $requirement->title }}:</strong> {{ $requirement->content }}</li>
                    @endforeach
                </ol>
                <p>Persyaratan ini perlu dipenuhi sebelum konfirmasi booking. Untuk informasi lebih lanjut, hubungi admin di <a href="{{ $businessWhatsappUrl }}" target="_blank" rel="noopener">{{ $businessSettings['whatsapp'] ?? config('business.whatsapp') }}</a>.</p>
            </div>
        </section>
    @endif
@endsection
