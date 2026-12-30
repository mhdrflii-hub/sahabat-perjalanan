<?php

namespace Tests\Feature;

use App\Models\Car;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FleetPricingSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_new_fleet_with_specs_and_prices(): void
    {
        $this->seed(CarSeeder::class);

        $this->assertSame(24, Car::query()->count());

        $zenix = Car::query()->with('pricing')->where('slug', 'innova-zenix')->firstOrFail();
        $this->assertSame(7, $zenix->passenger_capacity);
        $this->assertSame('Hybrid', $zenix->fuel_type);
        $this->assertSame('Matic', $zenix->transmission);
        $this->assertSame(1500000, $zenix->pricing->daily_price);
        $this->assertSame(9000000, $zenix->pricing->weekly_price);
        $this->assertSame(18000000, $zenix->pricing->monthly_price);

        $hiace = Car::query()->with('pricing')->where('slug', 'hiace')->firstOrFail();
        $this->assertSame(15, $hiace->passenger_capacity);
        $this->assertSame('Diesel', $hiace->fuel_type);
        $this->assertSame('Manual', $hiace->transmission);
        $this->assertNull($hiace->pricing->daily_price);
        $this->assertNull($hiace->pricing->weekly_price);
        $this->assertSame(23000000, $hiace->pricing->monthly_price);

        $alphard = Car::query()->with('pricing')->where('slug', 'alphard-g')->firstOrFail();
        $this->assertSame(45000000, $alphard->pricing->monthly_price);
    }

    public function test_pricing_migration_is_idempotent_and_preserves_old_daily_weekly_prices(): void
    {
        $this->seed(CarSeeder::class);

        $avanza = Car::query()->with('pricing')->where('slug', 'avanza-grand-at')->firstOrFail();
        $avanza->pricing()->update([
            'daily_price' => 111000,
            'weekly_price' => 222000,
            'monthly_price' => 1,
        ]);

        $migration = require database_path('migrations/2026_12_30_214500_add_fuel_type_and_sync_fleet_pricing.php');
        $migration->up();
        $migration->up();

        $avanza->refresh()->load('pricing');
        $this->assertSame(111000, $avanza->pricing->daily_price);
        $this->assertSame(222000, $avanza->pricing->weekly_price);
        $this->assertSame(7000000, $avanza->pricing->monthly_price);
        $this->assertSame(24, Car::query()->count());
    }
}
