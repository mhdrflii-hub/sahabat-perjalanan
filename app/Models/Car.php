<?php

namespace App\Models;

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
}
