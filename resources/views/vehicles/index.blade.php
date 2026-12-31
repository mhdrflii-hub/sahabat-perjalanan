@extends('layouts.app')

@section('title', 'Armada')
@section('description', 'Lihat pilihan armada dan tarif rental mobil Sahabat Perjalanan di Depok.')

@section('content')
    <section class="page-hero fleet-hero">
        <div class="container">
            <p class="eyebrow">ARMADA SAHABAT PERJALANAN · DEPOK</p>
            <h1>Temukan mobil untuk perjalanan Anda.</h1>
            <p>Pilih kendaraan dan durasi sewa yang sesuai. Tarif setiap layanan ditampilkan terpisah sesuai harga yang tersedia.</p>
            <a class="button button-gold" href="{{ $businessWhatsappUrl }}?text={{ rawurlencode('Halo Sahabat Perjalanan, saya ingin bertanya tentang ketersediaan armada.') }}" target="_blank" rel="noopener">Tanya ketersediaan via WhatsApp</a>
        </div>
    </section>

    <section class="section" id="armada">
        <div class="container">
            <div class="section-heading">
                <div><p class="eyebrow">PILIHAN KENDARAAN</p><h2>Daftar tarif kendaraan</h2></div>
                <p>Rincian harga harian, mingguan, dan bulanan untuk setiap layanan tersedia di halaman detail kendaraan.</p>
            </div>
            @if (session('booking_error'))
                <div class="form-error" id="booking-error" tabindex="-1" role="alert" data-form-errors><p>{{ session('booking_error') }}</p></div>
            @endif
            @if ($errors->any())
                <div class="form-error" id="filter-form-errors" tabindex="-1" role="alert" data-form-errors><p>Filter tidak dapat diterapkan:</p><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            <form method="get" action="{{ route('vehicles.index') }}" class="fleet-filters">
                <span class="fleet-filter-field"><input id="filter-search" type="search" name="search" value="{{ old('search', $filters['search'] ?? '') }}" placeholder="Cari nama kendaraan" aria-label="Cari nama kendaraan" @error('search') aria-invalid="true" aria-describedby="search-error" @enderror>@error('search')<span class="field-error" id="search-error" role="alert">{{ $message }}</span>@enderror</span>
                <span class="fleet-filter-field"><select id="filter-category" name="category_id" aria-label="Kategori kendaraan" @error('category_id') aria-invalid="true" aria-describedby="category_id-error" @enderror>
                    <option value="">Semua kategori</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected(old('category_id', $filters['category_id'] ?? '') == $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>@error('category_id')<span class="field-error" id="category_id-error" role="alert">{{ $message }}</span>@enderror</span>
                <span class="fleet-filter-field"><input id="filter-max-price" type="text" inputmode="numeric" name="max_price" value="{{ old('max_price', isset($filters['max_price']) ? number_format($filters['max_price'], 0, ',', '.') : '') }}" placeholder="Harga harian maksimal, mis. 500.000" aria-label="Harga harian maksimal" @error('max_price') aria-invalid="true" aria-describedby="max_price-error" @enderror>@error('max_price')<span class="field-error" id="max_price-error" role="alert">{{ $message }}</span>@enderror</span>
                <span class="fleet-filter-field"><select id="filter-sort" name="sort" aria-label="Urutkan harga" @error('sort') aria-invalid="true" aria-describedby="sort-error" @enderror>
                    <option value="">Urutan bawaan</option>
                    <option value="price_asc" @selected(old('sort', $filters['sort'] ?? '') === 'price_asc')>Harga termurah</option>
                    <option value="price_desc" @selected(old('sort', $filters['sort'] ?? '') === 'price_desc')>Harga termahal</option>
                </select>@error('sort')<span class="field-error" id="sort-error" role="alert">{{ $message }}</span>@enderror</span>
                <button class="button button-dark fleet-filter-submit" type="submit">Terapkan</button>
                @if (array_filter($filters ?? []))
                    <a class="button button-outline-dark fleet-filter-submit" href="{{ route('vehicles.index') }}">Reset filter</a>
                @endif
            </form>
            <div class="vehicle-grid">
                @forelse ($cars as $car)
                    <article class="vehicle-card">
                        @include('vehicles.partials.card-image', ['car' => $car])
                        <div class="vehicle-info">
                            <h3>{{ $car->name }}</h3>
                            <p class="vehicle-type">{{ $car->category?->name ?? 'Kendaraan' }} · {{ in_array('self_drive', $availableBookingServices[$car->id] ?? [], true) ? 'Harga lepas kunci' : (in_array('with_driver', $availableBookingServices[$car->id] ?? [], true) ? 'Harga dengan Driver' : 'Tarif belum tersedia') }}</p>
                            @include('vehicles.partials.spec-row', ['car' => $car])
                            @if (in_array('self_drive', $availableBookingServices[$car->id] ?? [], true) && ($car->pricing?->daily_price ?? 0) > 0)
                                <p class="starting-price">Mulai <strong>Rp{{ number_format($car->pricing->daily_price, 0, ',', '.') }}</strong><span> / hari</span></p>
                            @elseif (in_array('self_drive', $availableBookingServices[$car->id] ?? [], true) && ($car->pricing?->weekly_price ?? 0) > 0)
                                <p class="starting-price">Mulai <strong>Rp{{ number_format($car->pricing->weekly_price, 0, ',', '.') }}</strong><span> / minggu</span></p>
                            @elseif (in_array('self_drive', $availableBookingServices[$car->id] ?? [], true) && ($car->pricing?->monthly_price ?? 0) > 0)
                                <p class="starting-price">Mulai <strong>Rp{{ number_format($car->pricing->monthly_price, 0, ',', '.') }}</strong><span> / bulan</span></p>
                            @elseif (in_array('with_driver', $availableBookingServices[$car->id] ?? [], true) && ($car->pricing?->driver_daily_price ?? 0) > 0)
                                <p class="starting-price">Mulai <strong>Rp{{ number_format($car->pricing->driver_daily_price, 0, ',', '.') }}</strong><span> / hari · dengan Driver</span></p>
                            @elseif (in_array('with_driver', $availableBookingServices[$car->id] ?? [], true) && ($car->pricing?->driver_weekly_price ?? 0) > 0)
                                <p class="starting-price">Mulai <strong>Rp{{ number_format($car->pricing->driver_weekly_price, 0, ',', '.') }}</strong><span> / minggu · dengan Driver</span></p>
                            @elseif (in_array('with_driver', $availableBookingServices[$car->id] ?? [], true) && ($car->pricing?->driver_monthly_price ?? 0) > 0)
                                <p class="starting-price">Mulai <strong>Rp{{ number_format($car->pricing->driver_monthly_price, 0, ',', '.') }}</strong><span> / bulan · dengan Driver</span></p>
                            @else
                                <p class="starting-price quote">Hubungi Admin untuk Informasi Harga</p>
                            @endif
                            <div class="vehicle-card-actions">
                                <a class="button button-outline-dark" href="{{ route('vehicles.show', $car) }}">Lihat Detail</a>
                                @if (($availableBookingServices[$car->id] ?? []) !== [])
                                    <a class="button button-dark" href="{{ route('bookings.create', $car) }}">Booking</a>
                                @endif
                            </div>
                        </div>
                    </article>
                @empty
                    <p class="empty-state">Kendaraan tidak ditemukan. Coba ubah kata kunci atau filter.</p>
                @endforelse
            </div>
            <p class="data-note">Kartu menampilkan tarif tersedia sebagai harga awal. Halaman detail menampilkan seluruh paket untuk masing-masing layanan.</p>
        </div>
    </section>

    <section class="section section-soft public-contact-strip">
        <div class="container public-contact-inner">
            <div><p class="eyebrow">BUTUH INFORMASI LEBIH LANJUT?</p><h2>Tanyakan pilihan yang sesuai dengan rencana Anda.</h2></div>
            <a class="button button-dark" href="{{ $businessWhatsappUrl }}?text={{ rawurlencode('Halo Sahabat Perjalanan, saya ingin bertanya tentang layanan rental mobil.') }}" target="_blank" rel="noopener">Hubungi Admin</a>
        </div>
    </section>
@endsection
