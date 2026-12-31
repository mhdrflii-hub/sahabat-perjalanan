<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingStatusService
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly ActivityLogger $activity,
    ) {}

    public function transition(Booking $booking, BookingStatus $newStatus, ?string $adminNote): Booking
    {
        $result = DB::transaction(function () use ($booking, $newStatus, $adminNote): Booking|false {
            $lockedBooking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $currentStatus = $lockedBooking->status;

            if ($this->hasExpiredHold($lockedBooking)) {
                $this->expireLockedBooking($lockedBooking);

                return false;
            }

            if (! $this->canTransition($currentStatus, $newStatus)) {
                throw ValidationException::withMessages([
                    'status' => 'Perubahan status booking tersebut tidak diizinkan.',
                ]);
            }

            if ($newStatus === BookingStatus::Confirmed) {
                $car = $lockedBooking->car()->lockForUpdate()->firstOrFail();
                if (! $car->is_active) {
                    throw ValidationException::withMessages([
                        'status' => 'Kendaraan sedang nonaktif, booking tidak dapat dikonfirmasi. Aktifkan kembali kendaraan atau tolak/batalkan booking.',
                    ]);
                }
            }

            if ($currentStatus === BookingStatus::PendingReview && $newStatus === BookingStatus::Confirmed) {
                $car = $lockedBooking->car()->lockForUpdate()->firstOrFail();
                $pickupDate = Carbon::parse($lockedBooking->pickup_date)->startOfDay();
                $returnDate = Carbon::parse($lockedBooking->return_date)->startOfDay();

                if (! $this->availability->isAvailable($car->id, $pickupDate, $returnDate, $lockedBooking->id)) {
                    throw ValidationException::withMessages([
                        'status' => 'Jadwal kendaraan sudah tidak tersedia pada tanggal tersebut.',
                    ]);
                }

                // Bayar di tempat saat serah terima: booking terkonfirmasi tidak lagi dibatasi masa hold pembayaran.
                $lockedBooking->expires_at = null;
            }

            $lockedBooking->status = $newStatus;
            $lockedBooking->recordAdminNote($adminNote);
            $lockedBooking->save();
            $this->activity->record(
                'booking.status_updated',
                'Status booking '.$lockedBooking->reference.' diubah menjadi '.$newStatus->label().'.',
                $lockedBooking,
                [
                    'before' => ['status' => $currentStatus->value],
                    'after' => ['status' => $newStatus->value],
                ],
            );

            return $lockedBooking;
        }, attempts: 3);

        if ($result === false) {
            throw ValidationException::withMessages([
                'status' => 'Masa penahanan booking telah berakhir dan booking telah kedaluwarsa.',
            ]);
        }

        return $result;
    }

    /**
     * @return list<BookingStatus>
     */
    public function availableTransitions(Booking $booking): array
    {
        if ($this->hasExpiredHold($booking)) {
            return [];
        }

        $carIsActive = $booking->relationLoaded('car')
            ? (bool) $booking->car?->is_active
            : (bool) $booking->car()->value('is_active');

        return array_values(array_filter(
            BookingStatus::cases(),
            fn (BookingStatus $status): bool => $this->canTransition($booking->status, $status)
                && ($status !== BookingStatus::Confirmed || $carIsActive),
        ));
    }

    public function expireIfElapsed(int $bookingId): bool
    {
        return DB::transaction(function () use ($bookingId): bool {
            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->first();

            if ($booking === null || ! $this->hasExpiredHold($booking)) {
                return false;
            }

            $this->expireLockedBooking($booking);

            return true;
        }, attempts: 3);
    }

    private function hasExpiredHold(Booking $booking): bool
    {
        if (! in_array($booking->status, [
            BookingStatus::PendingReview,
            BookingStatus::AwaitingPayment,
            BookingStatus::PaymentVerification,
        ], true)) {
            return false;
        }

        return $booking->expires_at === null || ! $booking->expires_at->isFuture();
    }

    private function expireLockedBooking(Booking $booking): void
    {
        $previousBookingStatus = $booking->status;
        $booking->status = BookingStatus::Expired;
        $booking->save();

        $this->activity->record(
            'booking.expired',
            'Masa penahanan booking '.$booking->reference.' telah berakhir.',
            $booking,
            [
                'before' => ['status' => $previousBookingStatus->value],
                'after' => ['status' => $booking->status->value],
            ],
        );

        $booking->payments()
            ->where('status', PaymentStatus::Pending->value)
            ->lockForUpdate()
            ->get()
            ->each(function (Payment $payment): void {
                $previousPaymentStatus = $payment->status;
                $payment->status = PaymentStatus::Expired;
                $payment->admin_note = 'Masa penahanan booking telah berakhir.';
                $payment->save();

                $this->activity->record(
                    'payment.expired',
                    'Pembayaran kedaluwarsa karena masa penahanan booking telah berakhir.',
                    $payment,
                    [
                        'before' => ['status' => $previousPaymentStatus->value],
                        'after' => ['status' => $payment->status->value],
                    ],
                );
            });
    }

    private function canTransition(BookingStatus $current, BookingStatus $next): bool
    {
        return match ($current) {
            BookingStatus::PendingReview => in_array($next, [
                BookingStatus::Confirmed,
                BookingStatus::Rejected,
                BookingStatus::Cancelled,
            ], true),
            BookingStatus::AwaitingPayment => in_array($next, [
                BookingStatus::Cancelled,
            ], true),
            BookingStatus::PaymentVerification => false,
            BookingStatus::Confirmed => in_array($next, [
                BookingStatus::Ongoing,
                BookingStatus::Cancelled,
            ], true),
            BookingStatus::Ongoing => $next === BookingStatus::Completed,
            BookingStatus::Completed,
            BookingStatus::Rejected,
            BookingStatus::Cancelled,
            BookingStatus::Expired => false,
        };
    }
}
