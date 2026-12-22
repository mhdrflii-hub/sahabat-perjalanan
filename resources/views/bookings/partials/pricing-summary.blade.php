@php
    $snapshot = $booking->pricing_snapshot ?? [];
    $serviceLabels = [
        'self_drive' => 'Lepas kunci',
        'with_driver' => 'Dengan Driver',
    ];
    $unitLabels = [
        'daily' => 'Harian',
        'weekly' => 'Mingguan',
        'monthly' => 'Bulanan',
    ];
@endphp

<div class="notice confirmation-total">
    <strong>Estimasi total biaya · {{ $serviceLabels[$snapshot['service_type'] ?? $booking->service_type] ?? 'Layanan' }}</strong>
    <p>Snapshot tarif untuk {{ $snapshot['duration_days'] ?? '-' }} hari.</p>
    @foreach ($snapshot['tariffs'] ?? [] as $tariff)
        <p>{{ $unitLabels[$tariff['unit'] ?? ''] ?? 'Tarif' }} × {{ $tariff['quantity'] ?? 1 }} · Rp{{ number_format($tariff['unit_price'] ?? 0, 0, ',', '.') }} per paket</p>
    @endforeach
    <p class="confirmation-total-amount">Rp{{ number_format($snapshot['total'] ?? $booking->total_price, 0, ',', '.') }}</p>
    <p>Nilai akhir menunggu konfirmasi admin.</p>
</div>
