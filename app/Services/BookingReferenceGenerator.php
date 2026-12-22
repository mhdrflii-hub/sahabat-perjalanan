<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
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

            return sprintf('SP-%s-%03d', $now->format('Ymd'), $nextSequence);
        }, attempts: 3);
    }
}
