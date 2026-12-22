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
                <p>Total snapshot <strong>Rp{{ number_format($booking->total_price, 0, ',', '.') }}</strong></p>
                <p>Status booking <strong>{{ $booking->status->label() }}</strong></p>
                @if ($booking->driver)<p>Driver <strong>{{ $booking->driver->name }}</strong></p>@endif
                @if ($booking->expires_at)<p>Batas hold <strong>{{ $booking->expires_at->format('d/m/Y H:i') }}</strong></p>@endif
            </section>
            <section class="admin-detail-card">
                <h2>Data pelanggan yang diberikan</h2>
                <p>Nama <strong>{{ $booking->customer_name }}</strong></p>
                <p>WhatsApp <strong>{{ $booking->customer_whatsapp }}</strong></p>
                <p>Email <strong>{{ $booking->customer_email ?: 'Tidak diberikan' }}</strong></p>
                <p>Catatan pelanggan <strong>{{ $booking->customer_notes ?: 'Tidak ada' }}</strong></p>
                @if ($booking->admin_note_history ?: $booking->admin_note)<p>Riwayat catatan admin <strong class="admin-note-history">{{ $booking->admin_note_history ?: $booking->admin_note }}</strong></p>@endif
                @if ($booking->service_type === 'self_drive')
                    <p>Persyaratan lepas kunci <strong>Dikonfirmasi saat pengajuan</strong></p>
                @endif
            </section>
        </div>

        @if ($statuses !== [])
            <section class="admin-detail-card admin-action-card">
                <h2>Perbarui status booking</h2>
                <form method="post" action="{{ route('admin.bookings.status', $booking) }}" class="admin-filters">
                    @csrf
                    @method('PUT')
                    <label for="booking-status">Status baru</label>
                    <select id="booking-status" name="status" required>
                        @foreach ($statuses as $status)
                            @if ($status !== $booking->status)
                                <option value="{{ $status->value }}" @selected(old('status') === $status->value)>{{ $status->label() }}</option>
                            @endif
                        @endforeach
                    </select>
                    <input name="admin_note" value="{{ old('admin_note') }}" maxlength="1000" placeholder="Catatan (wajib saat menolak)" aria-label="Catatan admin">
                    <button class="button button-gold" type="submit">Simpan status</button>
                </form>
                <p class="data-note">Konfirmasi pembayaran hanya dilakukan melalui menu verifikasi pembayaran setelah bukti diperiksa.</p>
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
            <h2>Snapshot harga saat booking</h2>
            <p>Durasi <strong>{{ $booking->pricing_snapshot['duration_days'] ?? '-' }} hari</strong></p>
            @foreach ($booking->pricing_snapshot['tariffs'] ?? [] as $tariff)
                <p>{{ ucfirst($tariff['unit']) }} × {{ $tariff['quantity'] }} <strong>Rp{{ number_format($tariff['unit_price'], 0, ',', '.') }}</strong></p>
            @endforeach
        </section>

        <section class="admin-detail-card">
            <h2>Riwayat pembayaran</h2>
            @forelse ($booking->payments as $payment)
                <p>{{ $payment->created_at->format('d/m/Y H:i') }} · Transfer manual <strong>Rp{{ number_format($payment->amount, 0, ',', '.') }} · {{ $payment->status->label() }}</strong></p>
                <p><a class="text-link" href="{{ route('admin.payments.proof', $payment) }}" target="_blank" rel="noopener">Buka bukti pembayaran</a>
                    @if ($payment->verifier)<strong>Ditinjau {{ $payment->verifier->name }} · {{ $payment->verified_at?->format('d/m/Y H:i') }}</strong>@endif
                </p>
                @if ($payment->admin_note)<p>Catatan pembayaran <strong>{{ $payment->admin_note }}</strong></p>@endif
            @empty
                <p>Belum ada bukti pembayaran.</p>
            @endforelse
        </section>
        <a class="text-link" href="{{ route('admin.bookings.index') }}">← Kembali ke booking</a>
    </div>
@endsection
