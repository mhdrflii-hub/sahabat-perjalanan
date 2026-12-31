<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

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
    /**
     * Identitas armada khusus stabil dan case-insensitive. Varian nama
     * seperti "Hiace Premio", "Toyota Hiace Commuter", dan
     * "Alphard G AT" tetap dikenali dari nama, slug, merek, atau model
     * dan tarifnya terkunci. Nama varian tidak dihapus; hanya identitas
     * persis Alphard/Alphard G dan Hiace/Toyota Hiace yang dikanonikkan.
     */
    public static function identityKey(?string $value): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '-', Str::lower(trim((string) $value))) ?? '', '-');
    }

    /** @param list<?string> $values */
    private static function identityContains(array $values, string $needle): bool
    {
        foreach ($values as $value) {
            $key = self::identityKey($value);
            $tokens = array_filter(explode('-', $key));
            if (in_array($needle, $tokens, true)
                || str_starts_with(str_replace('-', '', $key), $needle)) {
                return true;
            }
        }

        return false;
    }

    public static function isAlphardIdentity(?string $name, ?string $slug, ?string $make = null, ?string $model = null): bool
    {
        return self::identityContains([$slug, $name, $make, $model], 'alphard');
    }

    public static function isHiaceIdentity(?string $name, ?string $slug, ?string $make = null, ?string $model = null): bool
    {
        return self::identityContains([$slug, $name, $make, $model], 'hiace');
    }

    public static function isExactAlphardIdentity(?string $name, ?string $slug): bool
    {
        return array_intersect(
            [self::identityKey($slug), self::identityKey($name)],
            ['alphard', 'alphard-g'],
        ) !== [];
    }

    public static function isExactHiaceIdentity(?string $name, ?string $slug): bool
    {
        return array_intersect(
            [self::identityKey($slug), self::identityKey($name)],
            ['hiace', 'toyota-hiace'],
        ) !== [];
    }

    public function isAlphardG(): bool
    {
        return self::isAlphardIdentity($this->name, $this->slug, $this->make, $this->model);
    }

    public function isHiace(): bool
    {
        return self::isHiaceIdentity($this->name, $this->slug, $this->make, $this->model);
    }

    /** @return array<string, ?int>|null */
    public function enforcedPricing(): ?array
    {
        $nullPrices = array_fill_keys(Pricing::PRICE_FIELDS, null);
        if ($this->isAlphardG()) {
            return [...$nullPrices, 'monthly_price' => 45000000];
        }
        if ($this->isHiace()) {
            return $nullPrices;
        }

        return null;
    }

    protected static function booted(): void
    {
        static::saving(function (Car $car): void {
            if (self::isExactAlphardIdentity($car->name, $car->slug)) {
                $car->name = 'Alphard G';
                $car->slug = 'alphard-g';
            } elseif (self::isExactHiaceIdentity($car->name, $car->slug)) {
                $car->name = 'Hiace';
                $car->slug = 'hiace';
            } elseif (is_string($car->slug)) {
                // Varian seperti hiace-premio/alphard-g-at dipertahankan,
                // hanya slug-nya dinormalisasi; tarif tetap ditegakkan
                // lewat isAlphardG()/isHiace() saat mobil tersimpan.
                $car->slug = self::identityKey($car->slug);
            }
        });
        static::saved(function (Car $car): void {
            $prices = $car->enforcedPricing();
            if ($prices !== null) {
                $car->pricing()->updateOrCreate([], $prices);
            }
        });
    }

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
