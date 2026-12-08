@extends('layouts.app')

@section('title', 'Rental Mobil Depok')
@section('description', 'Temukan rental mobil lepas kunci dan dengan sopir di Depok. Pilih armada dan harga resmi Sahabat Perjalanan untuk sewa harian, mingguan, atau bulanan.')

@section('content')
    <div class="home-page">
        <section class="home-hero bg-midnight-navy text-white" aria-labelledby="home-title">
            <div class="home-hero-media">
                <div class="hero-image-fallback" data-image-placeholder hidden role="img" aria-label="Ilustrasi perjalanan Sahabat Perjalanan"><span>Perjalanan Anda dimulai di sini</span></div>
                <img
                    class="home-hero-image"
                    src="{{ asset(config('vehicle-images.hero')) }}"
                    alt="Toyota Alphard, Mitsubishi Pajero, dan Toyota Fortuner"
                    width="1672"
                    height="941"
                    fetchpriority="high"
                    loading="eager"
                    decoding="async"
                    data-vehicle-image
                >
            </div>
            <div class="home-hero-shade" aria-hidden="true"></div>
            <div class="container home-hero-grid">
                <div class="home-hero-copy">
                    <p class="home-hero-eyebrow"><span aria-hidden="true"></span> RENTAL MOBIL <b>•</b> DEPOK</p>
                    <h1 id="home-title">Perjalanan Lebih Seru.<span class="hero-highlight text-champagne-gold">Mulai dari Sini.</span></h1>
                    <p class="home-hero-lead">Dari city ride sampai perjalanan jauh, temukan mobil yang pas untuk setiap rencana. Lepas kunci atau dengan sopir, semua lebih mudah bersama Sahabat Perjalanan.</p>
                    <div class="hero-actions">
                        <a class="button button-gold hero-primary-cta" href="{{ route('vehicles.index') }}">
                            <svg class="icon" aria-hidden="true"><use href="#icon-car"></use></svg>
                            Eksplor Armada
                            <svg class="icon icon-small button-arrow" aria-hidden="true"><use href="#icon-arrow"></use></svg>
                        </a>
                        <a class="button button-outline hero-secondary-cta" href="{{ $businessWhatsappUrl }}?text={{ rawurlencode('Halo Sahabat Perjalanan, saya ingin berkonsultasi tentang rental mobil.') }}" target="_blank" rel="noopener">
                            <svg class="icon" aria-hidden="true"><use href="#icon-whatsapp"></use></svg>
                            Chat via WhatsApp
                        </a>
                    </div>
                    <ul class="home-hero-durations" aria-label="Pilihan durasi sewa">
                        <li><svg class="icon icon-small" aria-hidden="true"><use href="#icon-calendar"></use></svg>Harian</li>
                        <li><svg class="icon icon-small" aria-hidden="true"><use href="#icon-calendar"></use></svg>Mingguan</li>
                        <li><svg class="icon icon-small" aria-hidden="true"><use href="#icon-calendar"></use></svg>Bulanan</li>
                    </ul>
                </div>
            </div>
            <a class="hero-scroll-cue" href="#armada-unggulan" aria-label="Lihat armada unggulan">
                <span>JELAJAHI</span>
                <svg class="icon icon-small" aria-hidden="true"><use href="#icon-chevron"></use></svg>
            </a>
        </section>

        <section class="home-benefit-strip" aria-label="Keunggulan Sahabat Perjalanan">
            <div class="container">
                <ul class="benefit-glass">
                    <li>
                        <svg class="icon benefit-icon" aria-hidden="true"><use href="#icon-car"></use></svg>
                        <span><strong>Pilihan Mobil Lengkap</strong><small>Untuk berbagai kebutuhan perjalanan.</small></span>
                    </li>
                    <li>
                        <svg class="icon benefit-icon" aria-hidden="true"><use href="#icon-user"></use></svg>
                        <span><strong>Lepas Kunci / Dengan Sopir</strong><small>Sesuaikan dengan kenyamanan Anda.</small></span>
                    </li>
                    <li>
                        <svg class="icon benefit-icon" aria-hidden="true"><use href="#icon-calendar"></use></svg>
                        <span><strong>Durasi Fleksibel</strong><small>Harian, mingguan, atau bulanan.</small></span>
                    </li>
                    <li>
                        <svg class="icon benefit-icon" aria-hidden="true"><use href="#icon-tag"></use></svg>
                        <span><strong>Harga Jelas</strong><small>Informasi tarif lepas kunci.</small></span>
                    </li>
                </ul>
            </div>
        </section>

        <section class="home-showcase section" id="armada-unggulan" aria-labelledby="featured-title" data-reveal>
            <div class="container featured-layout">
                <div class="featured-intro">
                    <p class="eyebrow"><span class="eyebrow-slash" aria-hidden="true"></span> ARMADA UNGGULAN</p>
                    <h2 id="featured-title">Pilihan Terbaik untuk Perjalanan Anda.</h2>
                    <a class="button button-outline-dark featured-all-link" href="{{ route('vehicles.index') }}">
                        Lihat Semua Armada
                        <svg class="icon icon-small" aria-hidden="true"><use href="#icon-arrow"></use></svg>
                    </a>
                </div>

                <div class="featured-vehicles">
                    @forelse ($cars as $car)
                        <article class="showcase-card {{ $loop->first ? 'showcase-card-featured' : '' }}">
                            <div class="showcase-card-visual">
                                @include('vehicles.partials.card-image', ['car' => $car])
                                <div class="showcase-card-heading">
                                    <span class="showcase-card-index">0{{ $loop->iteration }}</span>
                                    <h3>{{ $car->name }}</h3>
                                </div>
                            </div>
                            <div class="showcase-card-content">
                                <div class="showcase-card-price">
                                    <span>Mulai dari</span>
                                    @if (in_array('self_drive', $availableBookingServices[$car->id] ?? [], true) && $car->pricing?->daily_price !== null)
                                        <p><strong>Rp{{ number_format($car->pricing->daily_price, 0, ',', '.') }}</strong><span> / hari</span></p>
                                    @elseif (in_array('self_drive', $availableBookingServices[$car->id] ?? [], true) && $car->pricing?->weekly_price !== null)
                                        <p><strong>Rp{{ number_format($car->pricing->weekly_price, 0, ',', '.') }}</strong><span> / minggu</span></p>
                                    @elseif (in_array('self_drive', $availableBookingServices[$car->id] ?? [], true) && $car->pricing?->monthly_price !== null)
                                        <p><strong>Rp{{ number_format($car->pricing->monthly_price, 0, ',', '.') }}</strong><span> / bulan</span></p>
                                    @elseif (in_array('with_driver', $availableBookingServices[$car->id] ?? [], true) && $car->pricing?->driver_daily_price !== null)
                                        <p><strong>Rp{{ number_format($car->pricing->driver_daily_price, 0, ',', '.') }}</strong><span> / hari · dengan sopir</span></p>
                                    @elseif (in_array('with_driver', $availableBookingServices[$car->id] ?? [], true) && $car->pricing?->driver_weekly_price !== null)
                                        <p><strong>Rp{{ number_format($car->pricing->driver_weekly_price, 0, ',', '.') }}</strong><span> / minggu · dengan sopir</span></p>
                                    @elseif (in_array('with_driver', $availableBookingServices[$car->id] ?? [], true) && $car->pricing?->driver_monthly_price !== null)
                                        <p><strong>Rp{{ number_format($car->pricing->driver_monthly_price, 0, ',', '.') }}</strong><span> / bulan · dengan sopir</span></p>
                                    @else
                                        <p class="showcase-quote">Hubungi Admin</p>
                                    @endif
                                </div>
                                <div class="showcase-card-actions">
                                    <a class="showcase-detail-link" href="{{ route('vehicles.show', $car) }}">Lihat Detail <svg class="icon icon-small" aria-hidden="true"><use href="#icon-arrow"></use></svg></a>
                                    @if (in_array('self_drive', $availableBookingServices[$car->id] ?? [], true) || in_array('with_driver', $availableBookingServices[$car->id] ?? [], true))
                                        <a class="showcase-book-link" href="{{ route('bookings.create', $car) }}" aria-label="Booking {{ $car->name }}">Booking</a>
                                    @endif
                                </div>
                            </div>
                        </article>
                    @empty
                        <p class="empty-state">Informasi armada sedang disiapkan. Hubungi admin untuk menanyakan pilihan kendaraan.</p>
                    @endforelse
                </div>

                <aside class="featured-services" aria-labelledby="featured-services-title">
                    <p class="eyebrow">LAYANAN SEWA</p>
                    <h2 id="featured-services-title">Pilih cara bepergianmu.</h2>
                    <a class="featured-service-link" href="{{ route('vehicles.index') }}">
                        <svg class="icon featured-service-icon" aria-hidden="true"><use href="#icon-key"></use></svg>
                        <span><strong>Lepas Kunci</strong><small>Atur perjalanan sesuka hati, dengan kebebasan berkendara.</small></span>
                        <svg class="icon icon-small featured-service-arrow" aria-hidden="true"><use href="#icon-arrow"></use></svg>
                    </a>
                    <a class="featured-service-link" href="{{ $businessWhatsappUrl }}?text={{ rawurlencode('Halo Sahabat Perjalanan, saya ingin bertanya tentang layanan rental dengan sopir.') }}" target="_blank" rel="noopener">
                        <svg class="icon featured-service-icon" aria-hidden="true"><use href="#icon-steering"></use></svg>
                        <span><strong>Dengan Sopir</strong><small>Lebih santai di perjalanan, tanpa perlu memikirkan kemudi.</small></span>
                        <svg class="icon icon-small featured-service-arrow" aria-hidden="true"><use href="#icon-arrow"></use></svg>
                    </a>
                </aside>
                <p class="data-note featured-data-note">Tarif yang ditampilkan adalah harga resmi lepas kunci. Ilustrasi AI bukan foto fisik armada. Hubungi admin untuk tarif dengan sopir.</p>
            </div>
        </section>

        <section class="home-why section section-soft" aria-labelledby="why-title" data-reveal>
            <div class="container">
                <div class="section-heading home-section-heading">
                    <div>
                        <p class="eyebrow">KENAPA SAHABAT PERJALANAN</p>
                        <h2 id="why-title">Semua yang kamu butuhkan untuk mulai jalan.</h2>
                    </div>
                    <p>Pilih kendaraan dan cara sewa yang sesuai rencana, dengan informasi harga yang mudah dibandingkan.</p>
                </div>
                <div class="home-bento-grid">
                    <article class="bento-card bento-card-featured">
                        <span class="bento-icon"><svg class="icon" aria-hidden="true"><use href="#icon-car"></use></svg></span>
                        <p class="bento-label">PILIHAN MOBIL LENGKAP</p>
                        <h3>Temukan mobil sesuai kebutuhan.</h3>
                        <p>Lihat pilihan armada dan detail harga sebelum mengajukan booking.</p>
                        <a href="{{ route('vehicles.index') }}" aria-label="Jelajahi seluruh armada">Jelajahi armada <svg class="icon icon-small" aria-hidden="true"><use href="#icon-arrow"></use></svg></a>
                    </article>
                    <article class="bento-card bento-card-driver">
                        <span class="bento-icon"><svg class="icon" aria-hidden="true"><use href="#icon-steering"></use></svg></span>
                        <p class="bento-label">LEPAS KUNCI / DENGAN SOPIR</p>
                        <h3>Pilih cara bepergianmu.</h3>
                        <p>Sesuaikan layanan dengan kenyamanan perjalanan Anda.</p>
                    </article>
                    <article class="bento-card bento-card-duration">
                        <span class="bento-icon"><svg class="icon" aria-hidden="true"><use href="#icon-clock"></use></svg></span>
                        <p class="bento-label">DURASI FLEKSIBEL</p>
                        <h3>Atur waktu sewa.</h3>
                        <p>Harian, mingguan, atau bulanan.</p>
                    </article>
                    <article class="bento-card bento-card-price">
                        <span class="bento-icon"><svg class="icon" aria-hidden="true"><use href="#icon-tag"></use></svg></span>
                        <p class="bento-label">HARGA JELAS</p>
                        <h3>Bandingkan dengan mudah.</h3>
                        <p>Tarif lepas kunci tercantum di halaman detail kendaraan.</p>
                    </article>
                </div>
            </div>
        </section>

        <section class="home-service-experience section" id="layanan" aria-labelledby="services-title" data-reveal>
            <div class="container">
                <div class="section-heading home-section-heading">
                    <div>
                        <p class="eyebrow">PILIH PENGALAMANMU</p>
                        <h2 id="services-title">Perjalananmu, caramu.</h2>
                    </div>
                    <p>Layanan rental untuk rencana harian, perjalanan keluarga, maupun kebutuhan lainnya.</p>
                </div>
                <div class="service-experience-grid">
                    <article class="service-experience-card">
                        <img src="{{ asset(config('vehicle-images.vehicles.pajero-new-at')) }}" alt="Mitsubishi Pajero untuk layanan lepas kunci" width="1448" height="1086" loading="lazy" decoding="async">
                        <div class="service-experience-shade" aria-hidden="true"></div>
                        <div class="service-experience-content">
                            <p class="eyebrow">DRIVE YOUR WAY</p>
                            <h3>Lepas Kunci</h3>
                            <p>Atur perjalanan sesuka hati dengan kebebasan berkendara sesuai rencana Anda.</p>
                            <a class="button button-gold" href="{{ route('vehicles.index') }}">Lihat Armada <svg class="icon icon-small button-arrow" aria-hidden="true"><use href="#icon-arrow"></use></svg></a>
                        </div>
                    </article>
                    <article class="service-experience-card service-experience-driver">
                        <img src="{{ asset(config('vehicle-images.vehicles.alphard-g')) }}" alt="Toyota Alphard G putih untuk layanan dengan sopir" width="1448" height="1086" loading="lazy" decoding="async">
                        <div class="service-experience-shade" aria-hidden="true"></div>
                        <div class="service-experience-content">
                            <p class="eyebrow">SIT BACK &amp; ENJOY</p>
                            <h3>Dengan Sopir</h3>
                            <p>Lebih santai di perjalanan tanpa perlu memikirkan kemudi. Hubungi admin untuk informasi tarif.</p>
                            <a class="button button-outline" href="{{ $businessWhatsappUrl }}?text={{ rawurlencode('Halo Sahabat Perjalanan, saya ingin berkonsultasi tentang rental mobil dengan sopir.') }}" target="_blank" rel="noopener">Konsultasi via WhatsApp <svg class="icon icon-small button-arrow" aria-hidden="true"><use href="#icon-arrow"></use></svg></a>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <section class="home-booking section section-soft" aria-labelledby="booking-title" data-reveal>
            <div class="container">
                <div class="section-heading home-section-heading">
                    <div>
                        <p class="eyebrow">BOOKING MUDAH</p>
                        <h2 id="booking-title">Empat Langkah Menuju Perjalanan Anda.</h2>
                    </div>
                    <p>Pengajuan booking menahan tanggal sementara maksimal 24 jam, tetapi kendaraan belum dikonfirmasi. Admin akan memeriksa ketersediaan dan menghubungi Anda melalui WhatsApp secara manual.</p>
                </div>
                <ol class="home-booking-steps">
                    <li>
                        <span class="booking-step-icon"><svg class="icon" aria-hidden="true"><use href="#icon-car"></use></svg></span>
                        <span class="booking-step-number">01</span>
                        <strong>Pilih Mobil</strong>
                        <p>Temukan armada dan lihat tarif resmi lepas kunci.</p>
                    </li>
                    <li>
                        <span class="booking-step-icon"><svg class="icon" aria-hidden="true"><use href="#icon-calendar"></use></svg></span>
                        <span class="booking-step-number">02</span>
                        <strong>Tentukan Jadwal</strong>
                        <p>Isi rencana tanggal dan durasi sewa Anda.</p>
                    </li>
                    <li>
                        <span class="booking-step-icon"><svg class="icon" aria-hidden="true"><use href="#icon-file"></use></svg></span>
                        <span class="booking-step-number">03</span>
                        <strong>Kirim Booking</strong>
                        <p>Lengkapi data dan persyaratan yang diminta.</p>
                    </li>
                    <li>
                        <span class="booking-step-icon"><svg class="icon" aria-hidden="true"><use href="#icon-shield"></use></svg></span>
                        <span class="booking-step-number">04</span>
                        <strong>Konfirmasi Admin</strong>
                        <p>Admin memeriksa ketersediaan, lalu menghubungi Anda melalui WhatsApp secara manual untuk konfirmasi lanjutan.</p>
                    </li>
                </ol>
                <a class="button button-dark booking-flow-cta" href="{{ route('vehicles.index') }}">Mulai Booking <svg class="icon icon-small button-arrow" aria-hidden="true"><use href="#icon-arrow"></use></svg></a>
            </div>
        </section>

        <section class="home-requirements section" aria-labelledby="requirements-title" data-reveal>
            <div class="container home-requirements-layout">
                <div class="requirements-intro">
                    <p class="eyebrow">SEBELUM BERANGKAT</p>
                    <h2 id="requirements-title">Semua yang Perlu Kamu Siapkan.</h2>
                    <p>Pastikan persyaratan berikut dapat dipenuhi sebelum mengajukan sewa lepas kunci.</p>
                    <a class="text-link" href="{{ route('terms') }}">Lihat Syarat &amp; Ketentuan Lengkap <svg class="icon icon-small" aria-hidden="true"><use href="#icon-arrow"></use></svg></a>
                </div>
                <div class="home-requirements-accordion">
                    <details class="requirement-item">
                        <summary><span class="requirement-number">01</span><span>Dokumen penyewa</span><svg class="icon requirement-chevron" aria-hidden="true"><use href="#icon-chevron"></use></svg></summary>
                        <div class="requirement-answer"><p>Siapkan foto asli KTP, SIM A, dan Kartu Keluarga.</p></div>
                    </details>
                    <details class="requirement-item">
                        <summary><span class="requirement-number">02</span><span>Deposit atau jaminan</span><svg class="icon requirement-chevron" aria-hidden="true"><use href="#icon-chevron"></use></svg></summary>
                        <div class="requirement-answer"><p>Deposit jaminan sewa dalam/luar kota Rp2.000.000 atau alternatif jaminan motor, STNK, kunci, dan KTP.</p></div>
                    </details>
                    <details class="requirement-item">
                        <summary><span class="requirement-number">03</span><span>Kesesuaian alamat</span><svg class="icon requirement-chevron" aria-hidden="true"><use href="#icon-chevron"></use></svg></summary>
                        <div class="requirement-answer"><p>Alamat pada KTP harus sesuai dengan alamat rumah.</p></div>
                    </details>
                    <details class="requirement-item">
                        <summary><span class="requirement-number">04</span><span>Kondisi kendaraan</span><svg class="icon requirement-chevron" aria-hidden="true"><use href="#icon-chevron"></use></svg></summary>
                        <div class="requirement-answer"><p>Kendaraan dikembalikan dalam kondisi yang sama seperti saat pengambilan.</p></div>
                    </details>
                    <details class="requirement-item">
                        <summary><span class="requirement-number">05</span><span>Durasi dan tarif sewa</span><svg class="icon requirement-chevron" aria-hidden="true"><use href="#icon-chevron"></use></svg></summary>
                        <div class="requirement-answer"><p>Durasi sewa tersedia harian, mingguan, dan bulanan. Tarif dengan sopir dapat ditanyakan langsung kepada admin.</p></div>
                    </details>
                </div>
            </div>
        </section>

        <section class="home-final-cta" aria-labelledby="final-cta-title" data-reveal>
            <div class="container final-cta-inner">
                <div class="final-cta-copy">
                    <p class="eyebrow">SAHABAT PERJALANAN · DEPOK</p>
                    <h2 id="final-cta-title">Your Next Journey Starts Here.</h2>
                    <p>Udah punya rencana? Tinggal pilih mobilnya. Sahabat Perjalanan siap bantu perjalananmu.</p>
                </div>
                <div class="final-cta-actions">
                    <a class="button button-gold" href="{{ route('vehicles.index') }}">Temukan Mobilmu <svg class="icon icon-small button-arrow" aria-hidden="true"><use href="#icon-arrow"></use></svg></a>
                    <a class="button button-outline" href="{{ $businessWhatsappUrl }}?text={{ rawurlencode('Halo Sahabat Perjalanan, saya ingin bertanya tentang penyewaan mobil.') }}" target="_blank" rel="noopener"><svg class="icon" aria-hidden="true"><use href="#icon-whatsapp"></use></svg> Chat Admin</a>
                </div>
            </div>
        </section>
    </div>
@endsection
