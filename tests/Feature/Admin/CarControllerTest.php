<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\Category;
use App\Models\Pricing;
use App\Models\User;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CarControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_fleet_displays_vehicle_types_instead_of_physical_unit_availability(): void
    {
        $this->seed(CarSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get(route('admin.cars.index'));

        $response->assertOk()
            ->assertSee('Setiap baris mewakili jenis kendaraan di katalog, bukan jumlah unit fisik.')
            ->assertSee('Aktivitas booking hari ini')
            ->assertSee('Tidak ada booking untuk jenis ini hari ini')
            ->assertDontSee('Tersedia hari ini');
    }

    public function test_admin_can_create_vehicle_without_invented_rates_and_upload_photos(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin']);
        $category = Category::query()->create(['name' => 'MPV', 'slug' => 'mpv']);

        $this->actingAs($admin)
            ->get(route('admin.cars.create'))
            ->assertOk()
            ->assertSee('name="category_id"', false)
            ->assertSee('name="transmission"', false)
            ->assertSee('name="passenger_capacity"', false)
            ->assertSee('name="description"', false);

        $response = $this->actingAs($admin)->post(route('admin.cars.store'), [
            'name' => 'Unit Baru AT',
            'slug' => 'unit-baru-at',
            'category_id' => $category->id,
            'make' => 'Merek dikonfirmasi',
            'model' => 'Tipe dikonfirmasi',
            'year' => '2025',
            'transmission' => 'Automatic',
            'passenger_capacity' => '5',
            'luggage_capacity' => '2',
            'unit_count' => '3',
            'description' => 'Deskripsi yang dikonfirmasi admin.',
            'features' => "AC\nBluetooth",
            'is_active' => '1',
            'images' => [UploadedFile::fake()->image('unit.jpg')],
        ]);
        $car = Car::query()->where('slug', 'unit-baru-at')->firstOrFail();
        $pricing = Pricing::query()->where('car_id', $car->id)->firstOrFail();

        $response->assertRedirect(route('admin.cars.edit', $car));
        $this->assertSame(['AC', 'Bluetooth'], $car->features);
        $this->assertNull($pricing->daily_price);
        $this->assertDatabaseHas('cars', [
            'id' => $car->id,
            'category_id' => $category->id,
            'transmission' => 'Automatic',
            'passenger_capacity' => 5,
            'unit_count' => 3,
            'description' => 'Deskripsi yang dikonfirmasi admin.',
        ]);
        $this->assertSame(1, $car->images()->count());
        Storage::disk('public')->assertExists($car->images()->first()->image_path);
        $activity = ActivityLog::query()
            ->where('event', 'car.created')
            ->where('subject_id', $car->id)
            ->firstOrFail();
        $this->assertSame('Unit Baru AT', $activity->properties['after']['name']);
        $this->assertSame(['AC', 'Bluetooth'], $activity->properties['after']['features']);

        $this->get(route('vehicles.show', $car))
            ->assertOk()
            ->assertSee('MPV')
            ->assertSee('Automatic')
            ->assertSee('5 Kursi')
            ->assertSee('Deskripsi yang dikonfirmasi admin.');
    }

    public function test_admin_can_update_vehicle_details_displayed_on_the_public_page(): void
    {
        $this->seed(CarSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $category = Category::query()->create(['name' => 'MPV', 'slug' => 'mpv']);
        $previousName = $car->name;
        $previousDescription = $car->description;

        $response = $this->actingAs($admin)->put(route('admin.cars.update', $car), [
            'name' => $car->name,
            'slug' => $car->slug,
            'category_id' => $category->id,
            'transmission' => 'Automatic',
            'passenger_capacity' => '7',
            'unit_count' => '2',
            'description' => 'Deskripsi terbaru yang telah dikonfirmasi.',
            'is_active' => '1',
        ]);

        $response->assertRedirect(route('admin.cars.edit', $car));
        $this->assertDatabaseHas('cars', [
            'id' => $car->id,
            'category_id' => $category->id,
            'transmission' => 'Automatic',
            'passenger_capacity' => 7,
            'unit_count' => 2,
            'description' => 'Deskripsi terbaru yang telah dikonfirmasi.',
        ]);
        $activity = ActivityLog::query()
            ->where('event', 'car.updated')
            ->where('subject_id', $car->id)
            ->firstOrFail();
        $this->assertSame($previousName, $activity->properties['before']['name']);
        $this->assertSame($previousDescription, $activity->properties['before']['description']);
        $this->assertSame($category->id, $activity->properties['after']['category_id']);
        $this->assertSame('Deskripsi terbaru yang telah dikonfirmasi.', $activity->properties['after']['description']);

        $this->get(route('vehicles.show', $car))
            ->assertOk()
            ->assertSee('MPV')
            ->assertSee('Automatic')
            ->assertSee('7 Kursi')
            ->assertSee('Deskripsi terbaru yang telah dikonfirmasi.');
    }

    public function test_admin_deactivation_logs_active_status_before_and_after(): void
    {
        $this->seed(CarSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();

        $this->actingAs($admin)
            ->delete(route('admin.cars.deactivate', $car))
            ->assertRedirect(route('admin.cars.index'));

        $activity = ActivityLog::query()
            ->where('event', 'car.deactivated')
            ->where('subject_id', $car->id)
            ->firstOrFail();
        $this->assertSame(['is_active' => true], $activity->properties['before']);
        $this->assertSame(['is_active' => false], $activity->properties['after']);
        $this->assertDatabaseHas('cars', [
            'id' => $car->id,
            'is_active' => false,
        ]);
    }

    public function test_renaming_car_to_hiace_variant_audits_invariant_price_change(): void
    {
        $this->seed(CarSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $pricing = Pricing::query()->where('car_id', $car->id)->firstOrFail();

        $this->actingAs($admin)->put(route('admin.cars.update', $car), [
            'name' => 'Hiace Premio',
            'slug' => 'hiace-premio',
            'transmission' => 'Manual',
            'passenger_capacity' => '15',
            'unit_count' => '1',
            'is_active' => '1',
        ])->assertRedirect(route('admin.cars.edit', $car));

        $activity = ActivityLog::query()
            ->where('event', 'pricing.updated')
            ->where('subject_id', $pricing->id)
            ->firstOrFail();
        $this->assertSame([
            'car_id' => $car->id,
            'car_name' => 'Hiace Premio',
            'invariant' => 'hiace',
            'before' => [
                'daily_price' => 400000,
                'weekly_price' => 2500000,
                'monthly_price' => 7000000,
                'driver_daily_price' => null,
                'driver_weekly_price' => null,
                'driver_monthly_price' => null,
            ],
            'after' => array_fill_keys(Pricing::PRICE_FIELDS, null),
        ], $activity->properties);
    }

    public function test_creating_alphard_car_audits_invariant_pricing_creation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.cars.store'), [
            'name' => 'Alphard G',
            'slug' => 'alphard-g',
            'transmission' => 'Automatic',
            'passenger_capacity' => '7',
            'unit_count' => '1',
            'is_active' => '1',
        ])->assertRedirect();

        $car = Car::query()->where('slug', 'alphard-g')->firstOrFail();
        $pricing = Pricing::query()->where('car_id', $car->id)->firstOrFail();
        $activity = ActivityLog::query()
            ->where('event', 'pricing.created')
            ->where('subject_id', $pricing->id)
            ->firstOrFail();
        $this->assertSame($car->id, $activity->properties['car_id']);
        $this->assertSame('Alphard G', $activity->properties['car_name']);
        $this->assertSame('alphard', $activity->properties['invariant']);
        $this->assertSame(
            array_fill_keys(Pricing::PRICE_FIELDS, null),
            $activity->properties['before'],
        );
        $this->assertSame(45000000, $activity->properties['after']['monthly_price']);
        $this->assertNull($activity->properties['after']['daily_price']);
    }
}
