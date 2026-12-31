<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Car;
use App\Models\CarMaintenancePeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class AvailabilityService
{
    public function isAvailable(
        int $carId,
        Carbon $pickupDate,
        Carbon $returnDate,
        ?int $exceptBookingId = null,
    ): bool {
        $car = Car::query()->findOrFail($carId);
        // Setengah-terbuka [ambil, kembali): hari kembali bebas untuk
        // booking berikutnya, dari arah mana pun booking dibuat.
        // Booking hari yang sama tetap memblokir hari itu.
        $lastBlockedDay = $returnDate->copy()->startOfDay()->gt($pickupDate->copy()->startOfDay())
            ? $returnDate->copy()->startOfDay()->subDay()
            : $pickupDate->copy()->startOfDay();
        $availability = $this->availabilityForRange($car, $pickupDate, $lastBlockedDay, $exceptBookingId);

        foreach ($availability as $day) {
            if ($day['available_units'] < 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, array{
     *     total_units: int,
     *     booked_units: int,
     *     pending_units: int,
     *     maintenance_units: int,
     *     available_units: int,
     *     status: string
     * }>
     */
    public function availabilityForRange(
        Car $car,
        Carbon $startDate,
        Carbon $endDate,
        ?int $exceptBookingId = null,
    ): array {
        $availability = $this->availabilityForCars(
            $car->newCollection([$car]),
            $startDate,
            $endDate,
            $exceptBookingId,
        );

        return $availability[$car->id];
    }

    /**
     * @param  EloquentCollection<int, Car>  $cars
     * @return array<int, array<string, array{
     *     total_units: int,
     *     booked_units: int,
     *     pending_units: int,
     *     maintenance_units: int,
     *     available_units: int,
     *     status: string
     * }>>
     */
    public function availabilityForCars(
        EloquentCollection $cars,
        Carbon $startDate,
        Carbon $endDate,
        ?int $exceptBookingId = null,
    ): array {
        $startDate = $startDate->copy()->startOfDay();
        $endDate = $endDate->copy()->startOfDay();

        if ($endDate->lt($startDate)) {
            throw new InvalidArgumentException('Availability date range must end on or after it starts.');
        }

        if ($cars->isEmpty()) {
            return [];
        }

        $carIds = $cars->modelKeys();
        $bookings = $this->overlappingBookings($carIds, $startDate, $endDate, $exceptBookingId)
            ->get(['car_id', 'status', 'pickup_date', 'return_date', 'expires_at'])
            ->groupBy('car_id');
        $maintenancePeriods = CarMaintenancePeriod::query()
            ->whereIn('car_id', $carIds)
            ->whereDate('start_date', '<=', $endDate->toDateString())
            ->whereDate('end_date', '>=', $startDate->toDateString())
            ->get(['car_id', 'start_date', 'end_date', 'unit_count'])
            ->groupBy('car_id');

        $availability = [];

        foreach ($cars as $car) {
            $availability[$car->id] = $this->availabilityForCar(
                $car,
                $startDate,
                $endDate,
                $bookings->get($car->id, collect()),
                $maintenancePeriods->get($car->id, collect()),
            );
        }

        return $availability;
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     * @param  Collection<int, CarMaintenancePeriod>  $maintenancePeriods
     * @return array<string, array{
     *     total_units: int,
     *     booked_units: int,
     *     pending_units: int,
     *     maintenance_units: int,
     *     available_units: int,
     *     status: string
     * }>
     */
    private function availabilityForCar(
        Car $car,
        Carbon $startDate,
        Carbon $endDate,
        Collection $bookings,
        Collection $maintenancePeriods,
    ): array {
        $availability = [];
        $totalUnits = max(1, (int) $car->unit_count);
        for ($date = $startDate->copy(); $date->lte($endDate); $date->addDay()) {
            $dateKey = $date->toDateString();
            $bookedUnits = 0;
            $pendingUnits = 0;
            $maintenanceUnits = 0;

            foreach ($bookings as $booking) {
                // Tanggal kembali bebas untuk booking berikutnya; booking
                // hari yang sama (ambil = kembali) tetap memblokir hari itu.
                $pickupKey = $booking->pickup_date->toDateString();
                $returnKey = $booking->return_date->toDateString();
                $blocksDay = $pickupKey === $returnKey
                    ? $dateKey === $pickupKey
                    : ($dateKey >= $pickupKey && $dateKey < $returnKey);
                if (! $blocksDay) {
                    continue;
                }

                $bookedUnits++;
                if (in_array($booking->status, [
                    BookingStatus::PendingReview,
                    BookingStatus::AwaitingPayment,
                    BookingStatus::PaymentVerification,
                ], true)) {
                    $pendingUnits++;
                }
            }

            foreach ($maintenancePeriods as $period) {
                if ($period->start_date->toDateString() <= $dateKey && $period->end_date->toDateString() >= $dateKey) {
                    $maintenanceUnits += $period->unit_count;
                }
            }

            $availableUnits = max(0, $totalUnits - $bookedUnits - $maintenanceUnits);
            $status = match (true) {
                ! $car->is_active => 'unavailable',
                $pendingUnits > 0 => 'pending',
                $availableUnits > 0 => 'available',
                $maintenanceUnits > 0 && $bookedUnits < $totalUnits => 'maintenance',
                default => 'booked',
            };

            $availability[$dateKey] = [
                'total_units' => $totalUnits,
                'booked_units' => $bookedUnits,
                'pending_units' => $pendingUnits,
                'maintenance_units' => $maintenanceUnits,
                'available_units' => $availableUnits,
                'status' => $status,
            ];
        }

        return $availability;
    }

    /**
     * @return Builder<Booking>
     */
    private function overlappingBookings(
        array $carIds,
        Carbon $startDate,
        Carbon $endDate,
        ?int $exceptBookingId,
    ): Builder {
        return Booking::query()
            ->whereIn('car_id', $carIds)
            ->whereIn('status', BookingStatus::blockingValues())
            ->where(function (Builder $query): void {
                $query->whereIn('status', [
                    BookingStatus::Confirmed->value,
                    BookingStatus::Ongoing->value,
                ])->orWhere(function (Builder $temporaryHold): void {
                    $temporaryHold
                        ->whereIn('status', [
                            BookingStatus::PendingReview->value,
                            BookingStatus::AwaitingPayment->value,
                            BookingStatus::PaymentVerification->value,
                        ])
                        ->whereNotNull('expires_at')
                        ->where('expires_at', '>', now());
                });
            })
            ->when($exceptBookingId !== null, fn (Builder $query): Builder => $query->where('id', '!=', $exceptBookingId))
            ->whereDate('pickup_date', '<=', $endDate->toDateString())
            ->where(function (Builder $query) use ($startDate): void {
                $query->whereDate('return_date', '>', $startDate->toDateString())
                    ->orWhere(function (Builder $sameDay) use ($startDate): void {
                        $sameDay->whereColumn('pickup_date', 'return_date')
                            ->whereDate('return_date', '>=', $startDate->toDateString());
                    });
            });
    }
}
