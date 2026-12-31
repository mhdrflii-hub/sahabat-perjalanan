<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'name',
    'slug',
    'is_active',
    'category_id',
    'make',
    'model',
    'year',
    'transmission',
    'fuel_type',
    'passenger_capacity',
    'luggage_capacity',
    'description',
    'features',
    'unit_count',
])]
class Car extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'features' => 'array',
            'year' => 'integer',
            'passenger_capacity' => 'integer',
            'luggage_capacity' => 'integer',
            'unit_count' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function pricing(): HasOne
    {
        return $this->hasOne(Pricing::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(CarImage::class)->orderBy('sort_order');
    }

    public function maintenancePeriods(): HasMany
    {
        return $this->hasMany(CarMaintenancePeriod::class);
    }

    /**
     * Booking aktif/mendatang yang masih memblokir unit: terkonfirmasi,
     * berlangsung, atau hold yang belum kedaluwarsa.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Booking>
     */
    public function activeFutureBookings()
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
            ->get(['id', 'status', 'pickup_date', 'return_date', 'expires_at']);
    }

    public function activeFutureBookingCount(): int
    {
        return $this->activeFutureBookings()->count();
    }

    /**
     * Jumlah unit terbanyak yang terpakai bersamaan pada satu hari,
     * termasuk unit yang sedang perawatan: menurunkan unit_count di
     * bawah angka ini membuat booking/perawatan yang sudah terjadwal
     * tidak muat.
     */
    public function peakActiveBookingUnits(): int
    {
        $events = [];
        foreach ($this->maintenancePeriods()
            ->whereDate('end_date', '>=', today())
            ->get(['start_date', 'end_date', 'unit_count']) as $period) {
            $start = $period->start_date->copy()->startOfDay();
            // Perawatan inklusif sampai end_date, jadi bebas hari sesudahnya.
            $end = $period->end_date->copy()->startOfDay()->addDay();
            $units = max(1, (int) $period->unit_count);
            $events[] = [$start->timestamp, $units];
            $events[] = [$end->timestamp, -$units];
        }
        foreach ($this->activeFutureBookings() as $booking) {
            $start = $booking->pickup_date->copy()->startOfDay();
            $end = $booking->return_date->copy()->startOfDay();
            if ($end->lte($start)) {
                $end = $start->copy()->addDay();
            }
            $events[] = [$start->timestamp, 1];
            $events[] = [$end->timestamp, -1];
        }
        // Akhir sebelum awal pada hari yang sama: hari kembali bebas.
        usort($events, fn (array $a, array $b): int => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);

        $current = 0;
        $peak = 0;
        foreach ($events as [, $delta]) {
            $current += $delta;
            $peak = max($peak, $current);
        }

        return $peak;
    }
}
