@php
    $databaseImage = $car->images->first();
    $localImagePath = config('vehicle-images.vehicles.'.$car->slug);
    $isAlphard = $car->slug === 'alphard-g';
    $imageSource = $databaseImage
        ? Storage::disk('public')->url($databaseImage->image_path)
        : ($localImagePath ? asset($localImagePath) : null);
    $fallbackSource = $databaseImage && $localImagePath ? asset($localImagePath) : null;
@endphp

<div class="vehicle-media{{ $isAlphard ? ' vehicle-media-alphard' : '' }}">
    <div class="vehicle-art vehicle-art-placeholder" data-image-placeholder @if ($imageSource) hidden @endif role="img" aria-label="{{ $car->name }} — foto kendaraan belum tersedia"><span>Foto kendaraan belum tersedia</span><b>SP</b></div>
    @if ($imageSource)
        <img
            class="vehicle-photo"
            src="{{ $imageSource }}"
            alt="{{ $databaseImage?->alt_text ?: $car->name }}"
            width="1448"
            height="1086"
            loading="lazy"
            decoding="async"
            data-vehicle-image
            @if ($fallbackSource) data-fallback-src="{{ $fallbackSource }}" @endif
        >
    @endif
</div>
