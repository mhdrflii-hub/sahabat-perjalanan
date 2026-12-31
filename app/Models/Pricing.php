<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'car_id',
    'daily_price',
    'weekly_price',
    'monthly_price',
    'driver_daily_price',
    'driver_weekly_price',
    'driver_monthly_price',
])]
class Pricing extends Model
{
    /** @var list<string> */
    public const PRICE_FIELDS = [
        'daily_price',
        'weekly_price',
        'monthly_price',
        'driver_daily_price',
        'driver_weekly_price',
        'driver_monthly_price',
    ];

    protected function casts(): array
    {
        return [
            'daily_price' => 'integer',
            'weekly_price' => 'integer',
            'monthly_price' => 'integer',
            'driver_daily_price' => 'integer',
            'driver_weekly_price' => 'integer',
            'driver_monthly_price' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Pricing $pricing): void {
            $car = $pricing->relationLoaded('car') ? $pricing->car : Car::query()->find($pricing->car_id);
            if ($car === null) {
                return;
            }
            if ($car->slug === 'alphard-g' || $car->name === 'Alphard G') {
                $pricing->daily_price = null;
                $pricing->weekly_price = null;
                $pricing->monthly_price = 45000000;
                $pricing->driver_daily_price = null;
                $pricing->driver_weekly_price = null;
                $pricing->driver_monthly_price = null;
            }
            if ($car->slug === 'hiace' || $car->name === 'Hiace') {
                foreach (self::PRICE_FIELDS as $field) {
                    $pricing->{$field} = null;
                }
            }
        });
    }

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }

    /**
     * Harga 0/negatif di database lama berarti tarif tidak tersedia,
     * bukan tarif Rp0: tampilkan sebagai kosong di semua permukaan.
     * Harga positif editan admin tidak disentuh.
     */
    private function priceOrNull(): Attribute
    {
        return Attribute::make(
            get: fn ($value): ?int => $value !== null && (int) $value > 0 ? (int) $value : null,
        );
    }

    protected function dailyPrice(): Attribute
    {
        return $this->priceOrNull();
    }

    protected function weeklyPrice(): Attribute
    {
        return $this->priceOrNull();
    }

    protected function monthlyPrice(): Attribute
    {
        return $this->priceOrNull();
    }

    protected function driverDailyPrice(): Attribute
    {
        return $this->priceOrNull();
    }

    protected function driverWeeklyPrice(): Attribute
    {
        return $this->priceOrNull();
    }

    protected function driverMonthlyPrice(): Attribute
    {
        return $this->priceOrNull();
    }
}
