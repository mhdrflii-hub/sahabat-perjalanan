<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\Pricing;
use App\Models\User;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        $this->assertSame($admin->id, $activity->user_id);
        $this->assertSame([
            'car_id' => $car->id,
            'car_name' => $car->name,
            'invariant' => null,
            'before' => [
                'daily_price' => 400000,
                'weekly_price' => 2500000,
                'monthly_price' => 7000000,
                'driver_daily_price' => null,
                'driver_weekly_price' => null,
                'driver_monthly_price' => null,
            ],
            'after' => [
                'daily_price' => 425000,
                'weekly_price' => 2700000,
                'monthly_price' => 7200000,
                'driver_daily_price' => null,
                'driver_weekly_price' => null,
                'driver_monthly_price' => null,
            ],
        ], $activity->properties);

        $this->get(route('vehicles.show', $car))
            ->assertOk()
            ->assertSee('Rp425.000')
            ->assertSee('Rp2.700.000')
            ->assertSee('Rp7.200.000');
    }

    public function test_alphard_price_update_audit_shows_invariant_before_and_after(): void
    {
        $this->seed(CarSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $car = Car::query()->where('slug', 'alphard-g')->firstOrFail();
        $pricing = Pricing::query()->where('car_id', $car->id)->firstOrFail();
        // Tarif basi yang melanggar invariant, seolah dari data lama.
        DB::table('pricings')->where('id', $pricing->id)->update([
            'daily_price' => 1000000,
            'weekly_price' => 6000000,
            'monthly_price' => 30000000,
            'driver_daily_price' => 250000,
            'driver_weekly_price' => 1500000,
            'driver_monthly_price' => 5000000,
        ]);

        $this->actingAs($admin)->put(route('admin.pricing.update', $pricing), [
            'daily_price' => '2000000',
            'weekly_price' => '12000000',
            'monthly_price' => '40000000',
            'driver_daily_price' => '300000',
            'driver_weekly_price' => '1800000',
            'driver_monthly_price' => '6000000',
        ])->assertRedirectToRoute('admin.pricing.index');

        $activity = ActivityLog::query()
            ->where('event', 'pricing.updated')
            ->where('subject_id', $pricing->id)
            ->firstOrFail();
        $this->assertSame([
            'car_id' => $car->id,
            'car_name' => 'Alphard G',
            'invariant' => 'alphard',
            'before' => [
                'daily_price' => 1000000,
                'weekly_price' => 6000000,
                'monthly_price' => 30000000,
                'driver_daily_price' => 250000,
                'driver_weekly_price' => 1500000,
                'driver_monthly_price' => 5000000,
            ],
            'after' => [
                'daily_price' => null,
                'weekly_price' => null,
                'monthly_price' => 45000000,
                'driver_daily_price' => null,
                'driver_weekly_price' => null,
                'driver_monthly_price' => null,
            ],
        ], $activity->properties);
    }

    public function test_hiace_price_update_audit_shows_invariant_before_and_after(): void
    {
        $this->seed(CarSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $car = Car::query()->where('slug', 'hiace')->firstOrFail();
        $pricing = Pricing::query()->where('car_id', $car->id)->firstOrFail();
        DB::table('pricings')->where('id', $pricing->id)->update([
            'daily_price' => 1500000,
            'monthly_price' => 25000000,
            'driver_daily_price' => 300000,
        ]);

        $this->actingAs($admin)->put(route('admin.pricing.update', $pricing), [
            'daily_price' => '2000000',
            'weekly_price' => '12000000',
            'monthly_price' => '30000000',
            'driver_daily_price' => '300000',
            'driver_weekly_price' => '1800000',
            'driver_monthly_price' => '6000000',
        ])->assertRedirectToRoute('admin.pricing.index');

        $activity = ActivityLog::query()
            ->where('event', 'pricing.updated')
            ->where('subject_id', $pricing->id)
            ->firstOrFail();
        $this->assertSame($car->id, $activity->properties['car_id']);
        $this->assertSame('Hiace', $activity->properties['car_name']);
        $this->assertSame('hiace', $activity->properties['invariant']);
        $this->assertSame([
            'daily_price' => 1500000,
            'weekly_price' => null,
            'monthly_price' => 25000000,
            'driver_daily_price' => 300000,
            'driver_weekly_price' => null,
            'driver_monthly_price' => null,
        ], $activity->properties['before']);
        $this->assertSame(
            array_fill_keys(Pricing::PRICE_FIELDS, null),
            $activity->properties['after'],
        );
    }

    public function test_creating_pricing_for_invariant_car_is_audited(): void
    {
        $this->seed(CarSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $car = Car::query()->where('slug', 'alphard-g')->firstOrFail();
        DB::table('pricings')->where('car_id', $car->id)->delete();

        $this->actingAs($admin)
            ->post(route('admin.pricing.store', $car))
            ->assertRedirect();

        $pricing = Pricing::query()->where('car_id', $car->id)->firstOrFail();
        $activity = ActivityLog::query()
            ->where('event', 'pricing.created')
            ->where('subject_id', $pricing->id)
            ->firstOrFail();
        $this->assertSame($car->id, $activity->properties['car_id']);
        $this->assertSame('alphard', $activity->properties['invariant']);
        $this->assertSame(
            array_fill_keys(Pricing::PRICE_FIELDS, null),
            $activity->properties['before'],
        );
        $this->assertSame(45000000, $activity->properties['after']['monthly_price']);
        $this->assertNull($activity->properties['after']['daily_price']);
    }
}
