@php
    $rateGroups = [
        'LEPAS KUNCI' => [
            'Harian' => $pricing?->daily_price,
            'Mingguan' => $pricing?->weekly_price,
            'Bulanan' => $pricing?->monthly_price,
        ],
        'DENGAN DRIVER' => [
            'Harian' => $pricing?->driver_daily_price,
            'Mingguan' => $pricing?->driver_weekly_price,
            'Bulanan' => $pricing?->driver_monthly_price,
        ],
    ];
@endphp

@foreach ($rateGroups as $serviceLabel => $rates)
    <p class="eyebrow">{{ $serviceLabel }}</p>
    <div class="price-table">
        @foreach ($rates as $label => $price)
            <div>
                <span>{{ $label }}</span>
                @if ($price !== null && $price > 0)
                    <strong>Rp{{ number_format($price, 0, ',', '.') }}</strong>
                @else
                    <strong class="quote">Hubungi Admin untuk Informasi Harga</strong>
                @endif
            </div>
        @endforeach
    </div>
@endforeach
