<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Driver;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DriverAssignmentService
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function assign(Booking $booking, ?int $driverId): void
    {
        DB::transaction(function () use ($booking, $driverId): void {
            $lockedBooking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($lockedBooking->service_type !== 'with_driver'
                || ! in_array($lockedBooking->status, [BookingStatus::Confirmed, BookingStatus::Ongoing], true)) {
                throw ValidationException::withMessages([
                    'driver_id' => 'Driver hanya dapat ditetapkan pada booking dengan layanan Driver yang sudah dikonfirmasi.',
                ]);
            }

            $driver = null;
            if ($driverId !== null) {
                $driver = Driver::query()->whereKey($driverId)->lockForUpdate()->firstOrFail();
                if ($driver->availability_status !== 'available') {
                    throw ValidationException::withMessages([
                        'driver_id' => 'Driver tidak tersedia untuk penugasan.',
                    ]);
                }

                $conflictExists = Booking::query()
                    ->where('driver_id', $driver->id)
                    ->where('id', '!=', $lockedBooking->id)
                    ->whereIn('status', [
                        BookingStatus::PaymentVerification->value,
                        BookingStatus::Confirmed->value,
                        BookingStatus::Ongoing->value,
                    ])
                    ->whereDate('pickup_date', '<=', $lockedBooking->return_date->toDateString())
                    ->whereDate('return_date', '>=', $lockedBooking->pickup_date->toDateString())
                    ->exists();

                if ($conflictExists) {
                    throw ValidationException::withMessages([
                        'driver_id' => 'Driver sudah memiliki penugasan pada tanggal tersebut.',
                    ]);
                }
            }

            $previousDriverId = $lockedBooking->driver_id;
            $lockedBooking->driver()->associate($driver);
            $lockedBooking->save();
            $this->activity->record(
                'booking.driver_assigned',
                $driver === null
                    ? 'Penugasan Driver untuk booking '.$lockedBooking->reference.' dihapus.'
                    : 'Driver '.$driver->name.' ditetapkan pada booking '.$lockedBooking->reference.'.',
                $lockedBooking,
                [
                    'before' => ['driver_id' => $previousDriverId],
                    'after' => ['driver_id' => $driver?->id],
                ],
            );
        }, attempts: 3);
    }
}
