@if ($car->passenger_capacity || $car->fuel_type || $car->transmission)
    <div class="vehicle-spec-row">
        <div><span>Kursi</span><strong>{{ $car->passenger_capacity ? $car->passenger_capacity.' Kursi' : '-' }}</strong></div>
        <div><span>BBM</span><strong>{{ $car->fuel_type ?: '-' }}</strong></div>
        <div><span>Transmisi</span><strong>{{ $car->transmission ?: '-' }}</strong></div>
    </div>
@endif
