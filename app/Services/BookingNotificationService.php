<?php

namespace App\Services;

use App\Jobs\SendAdminPushNotification;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;

class BookingNotificationService
{

    /**
     * Persist an idempotent database notification for each authorized admin.
     *
     * @throws JsonException
     */
    public function notifyAdmins(Booking $booking): void
    {
        $booking->loadMissing('car');
        $now = now();
        $data = json_encode([
            'booking_id' => $booking->getKey(),
            'reference' => $booking->reference,
            'customer_name' => $booking->customer_name,
            'car_name' => $booking->car->name,
            'service_type' => $booking->service_type === 'with_driver' ? 'Dengan Driver' : 'Lepas kunci',
            'pickup_date' => $booking->pickup_date->toDateString(),
            'return_date' => $booking->return_date->toDateString(),
        ], JSON_THROW_ON_ERROR);

        User::query()
            ->where('role', 'admin')
            ->each(function (User $admin) use ($booking, $data, $now): void {
                DB::table('notifications')->insertOrIgnore([
                    'id' => (string) Str::uuid(),
                    'type' => 'booking.created',
                    'notifiable_type' => $admin->getMorphClass(),
                    'notifiable_id' => $admin->getKey(),
                    'data' => $data,
                    'dedupe_key' => 'booking-'.$booking->getKey().'-admin-'.$admin->getKey(),
                    'read_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });

        // Push dikirim setelah response pelanggan selesai, bukan menahan
        // request booking. Koneksi sync dipaksa: Hostinger tidak punya
        // queue worker tetap, jadi job database akan mengantre selamanya
        // dan push tidak pernah terkirim.
        SendAdminPushNotification::dispatch()->onConnection('sync')->afterResponse();
    }
}
