<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use Illuminate\Support\Carbon;

class AvailabilityService
{
    public function isAvailable(
        int $carId,
        Carbon $pickupDate,
        Carbon $returnDate,
        ?int $exceptBookingId = null,
    ): bool {
        return ! Booking::query()
            ->where('car_id', $carId)
            ->whereIn('status', BookingStatus::blockingValues())
            ->where(function ($query): void {
                $query->whereIn('status', [
                    BookingStatus::Confirmed->value,
                    BookingStatus::Ongoing->value,
                ])->orWhere(function ($temporaryHold): void {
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
            ->when($exceptBookingId !== null, fn ($query) => $query->where('id', '!=', $exceptBookingId))
            ->whereDate('pickup_date', '<=', $returnDate->toDateString())
            ->whereDate('return_date', '>=', $pickupDate->toDateString())
            ->exists();
    }
}
