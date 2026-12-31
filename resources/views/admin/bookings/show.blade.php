@extends('layouts.admin')

@section('title', 'Booking '.$booking->reference)

@section('content')
    <div class="admin-content">
        <p class="eyebrow">DETAIL BOOKING · {{ $booking->reference }}</p>
        <h1>{{ $booking->customer_name }}</h1>
        <p class="admin-intro">Informasi penyewaan, pembayaran, dan status operasional booking.</p>
        @if (session('status'))<p class="success-message">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="form-error">{{ $errors->first() }}</div>@endif

        <div class="admin-detail-grid">
            <section class="admin-detail-card">
                <h2>Rincian sewa</h2>
                <p>Kendaraan <strong>{{ $booking->car->name }}</strong></p>
                <p>Layanan <strong>{{ $booking->service_type === 'self_drive' ? 'Lepas kunci' : 'Dengan Driver' }}</strong></p>
                <p>Tanggal <strong>{{ $booking->pickup_date->format('d/m/Y') }} – {{ $booking->return_date->format('d/m/Y') }}</strong></p>
                <p>Pengambilan <strong>{{ $booking->pickup_location }}</strong></p>
                <p>Pengembalian <strong>{{ $booking->return_location }}</strong></p>
                <p>Total tarif saat booking <strong>Rp{{ number_format($booking->total_price, 0, ',', '.') }}</strong></p>
                <p>Status booking <strong>{{ $booking->effectiveStatus()->label() }}</strong></p>
                @if ($booking->driver)<p>Driver <strong>{{ $booking->driver->name }}</strong></p>@endif
                @if ($booking->expires_at)<p>Batas hold <strong>{{ $booking->expires_at->format('d/m/Y H:i') }}</strong></p>@endif
            </section>
            <section class="admin-detail-card">
                <h2>Data pelanggan yang diberikan</h2>
                <p>Nama <strong>{{ $booking->customer_name }}</strong></p>
                <p>WhatsApp <strong><a href="https://wa.me/{{ \App\Models\Customer::normalizeWhatsapp($booking->customer_whatsapp) }}" target="_blank" rel="noopener">{{ $booking->customer_whatsapp }}</a></strong></p>
                <p>Email <strong>{{ $booking->customer_email ?: 'Tidak diberikan' }}</strong></p>
                <p>Catatan pelanggan <strong>{{ $booking->customer_notes ?: 'Tidak ada' }}</strong></p>
                <p>Instagram <strong>@if($booking->customer_instagram)<a href="https://instagram.com/{{ $booking->customer_instagram }}" target="_blank" rel="noopener">{{ '@'.$booking->customer_instagram }}</a>@else Tidak diberikan @endif</strong></p>
                <p>TikTok <strong>@if($booking->customer_tiktok)<a href="https://tiktok.com/@{{ $booking->customer_tiktok }}" target="_blank" rel="noopener">{{ '@'.$booking->customer_tiktok }}</a>@else Tidak diberikan @endif</strong></p>
                <p>Kontak darurat <strong>{{ $booking->emergency_contact_name ?: 'Tidak diberikan' }}@if($booking->emergency_contact_relation) ({{ $booking->emergency_contact_relation }})@endif</strong></p>
                <p>Nomor kontak darurat <strong>@if($booking->emergency_contact_phone)<a href="https://wa.me/{{ \App\Models\Customer::normalizeWhatsapp($booking->emergency_contact_phone) }}" target="_blank" rel="noopener">{{ $booking->emergency_contact_phone }}</a>@else Tidak diberikan @endif</strong></p>
                @if ($booking->admin_note_history ?: $booking->admin_note)<p>Riwayat catatan admin <strong class="admin-note-history">{{ $booking->admin_note_history ?: $booking->admin_note }}</strong></p>@endif
                @if ($booking->service_type === 'self_drive')
                    <p>Persyaratan lepas kunci <strong>Dikonfirmasi saat pengajuan</strong></p>
                @endif
            </section>
        </div>

        @php
            $verifiedPayment = $booking->payments->first(fn ($payment) => $payment->status === \App\Enums\PaymentStatus::Verified);
        @endphp

        @if (in_array($booking->effectiveStatus(), [\App\Enums\BookingStatus::PendingReview, \App\Enums\BookingStatus::Confirmed, \App\Enums\BookingStatus::Ongoing], true))
            <section class="admin-detail-card admin-action-card">
                <h2>Perbarui status booking</h2>
                @if ($booking->effectiveStatus() === \App\Enums\BookingStatus::PendingReview)
                    @if ($booking->car->is_active)
                    <form method="post" action="{{ route('admin.bookings.status', $booking) }}" class="admin-filters" onsubmit="return confirm(@js('Terima order ' . $booking->reference . ' untuk ' . $booking->customer_name . '?'))">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="status" value="confirmed">
                        <button class="button button-gold" type="submit">Terima Order</button>
                    </form>
                    @else
                    <p class="form-error" role="alert">Kendaraan {{ $booking->car->name }} sedang nonaktif, jadi order ini tidak dapat diterima. Aktifkan kembali kendaraan di menu Armada bila memang sudah tersedia, atau tolak/batalkan order ini.</p>
                    @endif
                    <form method="post" action="{{ route('admin.bookings.status', $booking) }}" class="admin-filters" onsubmit="return confirm(@js('Tolak order ' . $booking->reference . ' untuk ' . $booking->customer_name . '?'))">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="status" value="rejected">
                        <input name="admin_note" value="{{ old('admin_note') }}" maxlength="1000" placeholder="Alasan penolakan (wajib)" aria-label="Alasan penolakan" required>
                        <button class="button" type="submit">Tolak</button>
                    </form>
                    <form method="post" action="{{ route('admin.bookings.status', $booking) }}" class="admin-filters" onsubmit="return confirm(@js('Batalkan booking ' . $booking->reference . ' untuk ' . $booking->customer_name . '?'))">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="status" value="cancelled">
                        <button class="button" type="submit">Batalkan</button>
                    </form>
                @elseif ($booking->effectiveStatus() === \App\Enums\BookingStatus::Confirmed)
                    <form method="post" action="{{ route('admin.bookings.status', $booking) }}" class="admin-filters" onsubmit="return confirm(@js('Mulai sewa ' . $booking->reference . ' untuk ' . $booking->customer_name . '?'))">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="status" value="ongoing">
                        <button class="button button-gold" type="submit">Mulai Sewa</button>
                    </form>
                    <form method="post" action="{{ route('admin.bookings.status', $booking) }}" class="admin-filters" onsubmit="return confirm(@js('Batalkan booking ' . $booking->reference . ' untuk ' . $booking->customer_name . '?'))">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="status" value="cancelled">
                        <button class="button" type="submit">Batalkan</button>
                    </form>
                @elseif ($booking->effectiveStatus() === \App\Enums\BookingStatus::Ongoing)
                    <form method="post" action="{{ route('admin.bookings.status', $booking) }}" class="admin-filters" onsubmit="return confirm(@js('Selesaikan sewa ' . $booking->reference . ' untuk ' . $booking->customer_name . '?'))">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="status" value="completed">
                        <button class="button button-gold" type="submit">Selesaikan Sewa</button>
                    </form>
                @endif
                <p class="data-note">Pembayaran dilakukan pelanggan di tempat saat serah terima mobil, sebelum mobil dipakai.</p>
            </section>
        @endif

        @if ($verifiedPayment || in_array($booking->status, [\App\Enums\BookingStatus::Confirmed, \App\Enums\BookingStatus::Ongoing], true))
            <section class="admin-detail-card admin-action-card">
                <h2>Pembayaran di tempat</h2>
                @if ($verifiedPayment)
                    <p class="success-message">Pembayaran sudah diterima: Rp{{ number_format($verifiedPayment->amount, 0, ',', '.') }} · {{ $verifiedPayment->status->label() }}@if ($verifiedPayment->verified_at) · {{ $verifiedPayment->verified_at->format('d/m/Y H:i') }}@endif</p>
                @else
                    <form method="post" action="{{ route('admin.bookings.payment-received', $booking) }}" class="admin-filters" onsubmit="return confirm(@js('Catat pembayaran diterima di tempat untuk booking ' . $booking->reference . '? Pastikan dana sudah diterima.'))">
                        @csrf
                        @method('PUT')
                        <button class="button button-gold" type="submit">Pembayaran Diterima di Tempat</button>
                    </form>
                    <p class="data-note">Catat setelah pembayaran diterima saat serah terima mobil.</p>
                @endif
            </section>
        @endif

        @if ($booking->service_type === 'with_driver' && in_array($booking->status->value, ['confirmed', 'ongoing'], true))
            <section class="admin-detail-card admin-action-card">
                <h2>Penugasan Driver</h2>
                <form method="post" action="{{ route('admin.bookings.driver', $booking) }}" class="admin-filters">
                    @csrf
                    @method('PUT')
                    <label for="booking-driver">Driver tersedia</label>
                    <select id="booking-driver" name="driver_id">
                        <option value="">Belum ditetapkan</option>
                        @foreach ($drivers as $driver)
                            <option value="{{ $driver->id }}" @selected($booking->driver_id === $driver->id)>{{ $driver->name }} · {{ $driver->whatsapp }}</option>
                        @endforeach
                        @if ($booking->driver && ! $drivers->contains('id', $booking->driver->id))
                            <option value="{{ $booking->driver->id }}" selected>{{ $booking->driver->name }} · tidak tersedia</option>
                        @endif
                    </select>
                    <button class="button button-gold" type="submit">Simpan Driver</button>
                </form>
            </section>
        @endif

        <section class="admin-detail-card">
            <h2>Rincian tarif saat booking</h2>
            <p>Durasi <strong>{{ $booking->pricing_snapshot['duration_days'] ?? '-' }} hari</strong></p>
            @foreach ($booking->pricing_snapshot['tariffs'] ?? [] as $tariff)
                <p>{{ ['daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan'][$tariff['unit'] ?? ''] ?? 'Tarif' }} × {{ $tariff['quantity'] }} <strong>Rp{{ number_format($tariff['unit_price'], 0, ',', '.') }}</strong></p>
            @endforeach
            @if (! empty($booking->pricing_snapshot['cap_note']))<p>{{ $booking->pricing_snapshot['cap_note'] }}</p>@endif
        </section>

        <section class="admin-detail-card">
            <h2>Riwayat pembayaran</h2>
            @forelse ($booking->payments as $payment)
                <p>{{ $payment->created_at->format('d/m/Y H:i') }} · {{ $payment->proof_path ? 'Transfer manual' : 'Pembayaran di tempat' }} <strong>Rp{{ number_format($payment->amount, 0, ',', '.') }} · {{ $payment->status->label() }}</strong></p>
                @if ($payment->proof_path)<p><a class="text-link" href="{{ route('admin.payments.proof', $payment) }}" target="_blank" rel="noopener">Buka bukti pembayaran</a></p>@endif
                <p>
                    @if ($payment->verifier)<strong>Ditinjau {{ $payment->verifier->name }} · {{ $payment->verified_at?->format('d/m/Y H:i') }}</strong>@endif
                </p>
                @if ($payment->admin_note)<p>Catatan pembayaran <strong>{{ $payment->admin_note }}</strong></p>@endif
            @empty
                <p>Belum ada pembayaran tercatat.</p>
            @endforelse
        </section>
        <a class="text-link" href="{{ route('admin.bookings.index') }}">← Kembali ke booking</a>
    </div>
@php $matchedCustomer = $booking->customer ?? \App\Models\Customer::query()->whereIn('whatsapp', [$booking->customer_whatsapp, \App\Models\Customer::normalizeWhatsapp($booking->customer_whatsapp)])->first(); @endphp
@if ($matchedCustomer)<p><a href="{{ route('admin.customers.show', $matchedCustomer) }}">Lihat Data Pelanggan</a></p>@endif
@endsection
