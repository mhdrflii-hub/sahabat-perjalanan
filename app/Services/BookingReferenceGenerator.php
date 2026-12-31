<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class BookingReferenceGenerator
{
    public function next(): string
    {
        return DB::transaction(function (): string {
            $now = now(config('app.timezone'));
            $date = $now->toDateString();

            DB::table('booking_reference_sequences')->insertOrIgnore([
                'reference_date' => $date,
                'last_sequence' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $sequence = DB::table('booking_reference_sequences')
                ->where('reference_date', $date)
                ->lockForUpdate()
                ->first();

            if ($sequence === null) {
                throw new RuntimeException('Booking reference sequence could not be locked.');
            }

            $nextSequence = (int) $sequence->last_sequence + 1;

            DB::table('booking_reference_sequences')
                ->where('reference_date', $date)
                ->update([
                    'last_sequence' => $nextSequence,
                    'updated_at' => $now,
                ]);

            // Sufiks acak membuat nomor booking tidak bisa ditebak dari urutan;
            // nomor lama tanpa sufiks tetap bisa dilacak apa adanya.
            return sprintf('SP-%s-%03d-%s', $now->format('Ymd'), $nextSequence, Str::upper(Str::random(4)));
        }, attempts: 3);
    }
}
