@extends('layouts.admin')

@section('title', 'Kalender Armada')

@section('content')
    <div class="admin-content">
        <div class="section-heading">
            <div><p class="eyebrow">KETERSEDIAAN OPERASIONAL</p><h1>Kalender armada</h1></div>
        </div>
        @if (session('status'))<p class="success-message">{{ session('status') }}</p>@endif
        <p class="admin-intro">Angka menunjukkan unit tersedia dibanding jumlah unit terdaftar. Data awal tiap jenis kendaraan adalah 1 unit sebagai batas aman; sesuaikan dengan armada fisik pada menu Armada sebelum mengandalkan kalender ini. Booking yang belum kedaluwarsa juga menahan kapasitas.</p>

        @php
            $monthNames = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
            $dayNames = [1 => 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
        @endphp
        <h2 class="calendar-month-title">{{ $monthNames[$month->month] }} {{ $month->year }}</h2>
        <div class="calendar-toolbar">
            <a class="button button-outline-dark" href="{{ route('admin.calendar.index', ['month' => $month->copy()->subMonthNoOverflow()->format('Y-m')]) }}" aria-label="Bulan sebelumnya">‹</a>
            <form method="get" action="{{ route('admin.calendar.index') }}">
                <label for="calendar-month">Bulan</label>
                <input id="calendar-month" name="month" type="month" value="{{ $month->format('Y-m') }}">
                <button class="button button-dark" type="submit">Lihat</button>
            </form>
            <a class="button button-outline-dark" href="{{ route('admin.calendar.index', ['month' => $month->copy()->addMonthNoOverflow()->format('Y-m')]) }}" aria-label="Bulan berikutnya">›</a>
        </div>

        <div class="calendar-legend" aria-label="Keterangan status">
            <span><i class="calendar-status-available"></i>Tersedia</span>
            <span><i class="calendar-status-pending"></i>Menunggu</span>
            <span><i class="calendar-status-booked"></i>Penuh</span>
            <span><i class="calendar-status-maintenance"></i>Perawatan</span>
            <span><i class="calendar-status-unavailable"></i>Nonaktif</span>
        </div>

        <div class="admin-table-wrap calendar-table-wrap">
            <table class="admin-table calendar-table">
                <thead><tr><th>Kendaraan</th>@foreach ($dates as $date)<th @if ($date->isToday()) class="is-today" aria-current="date" @endif><span>{{ $dayNames[$date->dayOfWeekIso] }}</span><strong>{{ $date->format('d') }}</strong>@if ($date->isToday())<span>Hari ini</span>@endif</th>@endforeach</tr></thead>
                <tbody>
                    @forelse ($cars as $car)
                        <tr>
                            <th scope="row"><a class="text-link" href="{{ route('admin.cars.edit', $car) }}">{{ $car->name }}</a><small>{{ $car->unit_count }} unit</small></th>
                            @foreach ($dates as $date)
                                @php($day = $availability[$car->id][$date->toDateString()])
                                <td><span class="calendar-cell calendar-status-{{ $day['status'] }} @if ($date->isToday()) is-today @endif" aria-label="{{ $car->name }}, {{ $dayNames[$date->dayOfWeekIso] }} {{ $date->format('d') }} {{ $monthNames[$date->month] }} {{ $date->year }}{{ $date->isToday() ? ' (hari ini)' : '' }}: {{ $day['available_units'] }} dari {{ $day['total_units'] }} unit tersedia">{{ $day['available_units'] }}/{{ $day['total_units'] }}</span></td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ $dates->count() + 1 }}">Belum ada kendaraan terdaftar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <section class="calendar-maintenance">
            <div class="section-heading"><div><p class="eyebrow">JADWAL PERAWATAN</p><h2>Catat unit yang tidak tersedia</h2></div></div>
            @if ($cars->isEmpty())
                <p class="admin-intro">Tambahkan kendaraan terlebih dahulu untuk membuat jadwal perawatan.</p>
            @else
                <form class="admin-form calendar-maintenance-form" method="post" action="{{ route('admin.calendar.maintenance.store') }}">
                    @csrf
                    @if ($errors->any())<div class="form-error"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
                    <label for="maintenance-car">Kendaraan</label>
                    <select id="maintenance-car" name="car_id" required>
                        <option value="">Pilih kendaraan</option>
                        @foreach ($cars as $car)<option value="{{ $car->id }}" @selected(old('car_id') == $car->id)>{{ $car->name }} ({{ $car->unit_count }} unit)</option>@endforeach
                    </select>
                    <div class="form-row">
                        <div><label for="maintenance-start">Mulai</label><input id="maintenance-start" name="start_date" type="date" value="{{ old('start_date') }}" required></div>
                        <div><label for="maintenance-end">Selesai</label><input id="maintenance-end" name="end_date" type="date" value="{{ old('end_date') }}" required></div>
                    </div>
                    <label for="maintenance-units">Jumlah unit perawatan</label><input id="maintenance-units" name="unit_count" type="number" min="1" max="100" value="{{ old('unit_count', 1) }}" required>
                    <label for="maintenance-note">Catatan (opsional)</label><input id="maintenance-note" name="note" maxlength="255" value="{{ old('note') }}">
                    <button class="button button-gold" type="submit">Simpan jadwal perawatan</button>
                </form>
            @endif

            @if ($maintenancePeriods->isNotEmpty())
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead><tr><th>Kendaraan</th><th>Periode</th><th>Unit</th><th>Catatan</th><th>Tindakan</th></tr></thead>
                        <tbody>
                            @foreach ($maintenancePeriods as $period)
                                <tr>
                                    <td data-label="Kendaraan">{{ $period->car?->name ?? 'Kendaraan' }}</td>
                                    <td data-label="Periode">{{ $period->start_date->format('d-m-Y') }} – {{ $period->end_date->format('d-m-Y') }}</td>
                                    <td data-label="Unit">{{ $period->unit_count }}</td>
                                    <td data-label="Catatan">{{ $period->note ?: '—' }}</td>
                                    <td data-label="Tindakan"><form method="post" action="{{ route('admin.calendar.maintenance.destroy', $period) }}" onsubmit="return confirm(@js('Hapus jadwal perawatan ' . ($period->car?->name ?? 'kendaraan') . ' ini?'))">@csrf @method('DELETE')<button class="text-link" type="submit">Hapus jadwal</button></form></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="admin-intro">Tidak ada jadwal perawatan pada bulan ini.</p>
            @endif
        </section>
    </div>
@endsection
