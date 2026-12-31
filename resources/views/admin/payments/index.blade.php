@extends('layouts.admin')

@section('title', 'Pembayaran')

@section('content')
    <div class="admin-content">
        <p class="eyebrow">PEMBAYARAN</p>
        <h1>Verifikasi pembayaran</h1>
        <p class="admin-intro">Periksa bukti transfer sebelum pembayaran diverifikasi dan booking dikonfirmasi.</p>
        @if (session('status'))<p class="success-message">{{ session('status') }}</p>@endif
        @if ($errors->any())<div class="form-error">{{ $errors->first() }}</div>@endif

        <form class="admin-filters" method="get" action="{{ route('admin.payments.index') }}">
            <input name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Cari booking, pelanggan, WhatsApp" aria-label="Cari pembayaran">
            <select name="status" aria-label="Filter status pembayaran">
                <option value="">Semua status</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
            <button class="button button-dark" type="submit">Filter</button>
        </form>

        <div class="admin-table-wrap">
            <table class="admin-table">
                <thead><tr><th>Booking</th><th>Pelanggan</th><th>Metode</th><th>Nominal</th><th>Bukti diterima</th><th>Status</th><th>Bukti</th><th>Tindakan</th></tr></thead>
                <tbody>
                    @forelse ($payments as $payment)
                        <tr>
                            <td data-label="Booking"><a class="text-link" href="{{ route('admin.bookings.show', $payment->booking) }}">{{ $payment->booking->reference }}</a></td>
                            <td data-label="Pelanggan">{{ $payment->booking->customer_name }}</td>
                            <td data-label="Metode">{{ $payment->proof_path ? 'Transfer manual' : 'Pembayaran di tempat' }}</td>
                            <td data-label="Nominal">Rp{{ number_format($payment->amount, 0, ',', '.') }}</td>
                            <td data-label="Bukti diterima">{{ $payment->created_at->format('d/m/Y H:i') }}</td>
                            <td data-label="Status">{{ $payment->status->label() }}</td>
                            <td data-label="Bukti">@if ($payment->proof_path)<a class="text-link" href="{{ route('admin.payments.proof', $payment) }}" target="_blank" rel="noopener">Lihat bukti</a>@else — @endif</td>
                            <td data-label="Tindakan">
                                @if ($payment->status === \App\Enums\PaymentStatus::Pending)
                                    <div class="payment-actions">
                                        <form method="post" action="{{ route('admin.payments.verify', $payment) }}" onsubmit="return confirm(@js('Verifikasi pembayaran booking ' . $payment->booking->reference . '? Pastikan dana sudah diterima.'))">@csrf @method('PUT')<button class="button button-gold" type="submit">Verifikasi</button></form>
                                        <form method="post" action="{{ route('admin.payments.reject', $payment) }}" onsubmit="return confirm(@js('Tolak pembayaran booking ' . $payment->booking->reference . '?'))">@csrf @method('PUT')<input name="admin_note" required maxlength="1000" placeholder="Alasan penolakan" aria-label="Alasan penolakan"><button class="button button-outline-dark" type="submit">Tolak</button></form>
                                    </div>
                                @elseif ($payment->admin_note)
                                    {{ $payment->admin_note }}
                                @else
                                    {{ $payment->verified_at?->format('d/m/Y H:i') ?: '—' }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8">Belum ada pembayaran yang cocok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $payments->links() }}
    </div>
@endsection
