<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\Pricing;
use App\Models\User;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_official_rates_and_public_detail_shows_them(): void
    {
        $this->seed(CarSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $pricing = Pricing::query()->where('car_id', $car->id)->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.pricing.edit', $pricing))
            ->assertOk()
            ->assertSee('name="daily_price"', false)
            ->assertSee('name="weekly_price"', false)
            ->assertSee('name="monthly_price"', false);

        $response = $this->actingAs($admin)->put(route('admin.pricing.update', $pricing), [
            'daily_price' => '425000',
            'weekly_price' => '2700000',
            'monthly_price' => '7200000',
        ]);

        $response->assertRedirectToRoute('admin.pricing.index');
        $this->assertDatabaseHas('pricings', [
            'id' => $pricing->id,
            'daily_price' => 425000,
            'weekly_price' => 2700000,
            'monthly_price' => 7200000,
            'driver_daily_price' => null,
            'driver_weekly_price' => null,
            'driver_monthly_price' => null,
        ]);
        $activity = ActivityLog::query()
            ->where('event', 'pricing.updated')
            ->where('subject_id', $pricing->id)
            ->firstOrFail();
        $this->assertSame([
            'daily_price' => 400000,
            'weekly_price' => 2500000,
            'monthly_price' => 7000000,
        ], $activity->properties['before']);
        $this->assertSame([
            'daily_price' => 425000,
            'weekly_price' => 2700000,
            'monthly_price' => 7200000,
        ], $activity->properties['after']);

        $this->get(route('vehicles.show', $car))
            ->assertOk()
            ->assertSee('Rp425.000')
            ->assertSee('Rp2.700.000')
            ->assertSee('Rp7.200.000');
    }
}
