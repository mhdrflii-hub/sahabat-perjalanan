<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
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

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }
}
