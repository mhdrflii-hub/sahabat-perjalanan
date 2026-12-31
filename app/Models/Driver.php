<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use App\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'whatsapp', 'license_number', 'availability_status', 'admin_notes'])]
class Driver extends Model
{
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** Booking mendatang yang masih aktif/terkonfirmasi untuk driver ini. */
    public function activeFutureBookingCount(): int
    {
        return $this->bookings()
            ->whereIn('status', BookingStatus::blockingValues())
            ->whereDate('return_date', '>=', today())
            ->where(function ($query): void {
                $query->whereIn('status', [
                    BookingStatus::Confirmed->value,
                    BookingStatus::Ongoing->value,
                ])->orWhere(function ($hold): void {
                    $hold->whereIn('status', [
                        BookingStatus::PendingReview->value,
                        BookingStatus::AwaitingPayment->value,
                        BookingStatus::PaymentVerification->value,
                    ])->whereNotNull('expires_at')->where('expires_at', '>', now());
                });
            })
            ->count();
    }
}
