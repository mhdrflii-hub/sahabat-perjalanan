<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Services\BookingStatusService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:expire-bookings')]
#[Description('Expire booking requests whose payment or review hold has elapsed')]
class ExpireBookings extends Command
{
    public function handle(BookingStatusService $statuses): int
    {
        $expiredCount = 0;

        Booking::query()
            ->whereIn('status', [
                BookingStatus::PendingReview->value,
                BookingStatus::AwaitingPayment->value,
                BookingStatus::PaymentVerification->value,
            ])
            ->where(function ($query): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '<=', now());
            })
            ->select('id')
            ->chunkById(100, function ($candidates) use (&$expiredCount, $statuses): void {
                foreach ($candidates as $candidate) {
                    if ($statuses->expireIfElapsed((int) $candidate->id)) {
                        $expiredCount++;
                    }
                }
            });

        $this->info("Expired {$expiredCount} booking(s).");

        return self::SUCCESS;
    }
}
