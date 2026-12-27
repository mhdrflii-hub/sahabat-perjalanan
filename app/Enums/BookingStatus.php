<?php

namespace App\Enums;

enum BookingStatus: string
{
    case PendingReview = 'pending_review';
    case AwaitingPayment = 'awaiting_payment';
    case PaymentVerification = 'payment_verification';
    case Confirmed = 'confirmed';
    case Ongoing = 'ongoing';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::PendingReview => 'Menunggu peninjauan admin',
            self::AwaitingPayment => 'Menunggu pembayaran',
            self::PaymentVerification => 'Menunggu verifikasi pembayaran',
            self::Confirmed => 'Dikonfirmasi',
            self::Ongoing => 'Sedang berlangsung',
            self::Completed => 'Selesai',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
            self::Expired => 'Kedaluwarsa',
        };
    }

    /**
     * @return list<self>
     */
    public function customerLabel(): string
    {
        return match ($this) {
            self::PendingReview, self::AwaitingPayment, self::PaymentVerification => 'Menunggu konfirmasi admin',
            self::Confirmed => 'Dikonfirmasi',
            self::Ongoing => 'Sedang berlangsung',
            self::Completed => 'Selesai',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
            self::Expired => 'Kedaluwarsa',
        };
    }

    public static function blockingAvailability(): array
    {
        return [
            self::PendingReview,
            self::AwaitingPayment,
            self::PaymentVerification,
            self::Confirmed,
            self::Ongoing,
        ];
    }

    /**
     * @return list<string>
     */
    public static function blockingValues(): array
    {
        return array_map(
            static fn (self $status): string => $status->value,
            self::blockingAvailability(),
        );
    }
}
