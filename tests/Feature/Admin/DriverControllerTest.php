<?php

namespace Tests\Feature\Admin;

use App\Enums\BookingStatus;
use App\Models\Car;
use App\Models\ActivityLog;
use App\Models\Driver;
use App\Models\Pricing;
use App\Models\User;
use App\Services\BookingService;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DriverControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_driver_details_and_view_assignment_history(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $driver = Driver::query()->create([
            'name' => 'Budi Lama',
            'whatsapp' => '081234567890',
            'availability_status' => 'available',
        ]);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        Pricing::query()->where('car_id', $car->id)->update(['driver_daily_price' => 500000]);
        $booking = app(BookingService::class)->create([
            'car_id' => $car->id,
            'service_type' => 'with_driver',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->addDay()->toDateString(),
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => 'Pelanggan Uji',
            'customer_whatsapp' => '081234567890',
        ])['booking'];
        $booking->update([
            'status' => BookingStatus::Confirmed,
            'driver_id' => $driver->id,
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->put(route('admin.drivers.update', $driver), [
                'name' => 'Budi Baru',
                'whatsapp' => '081298765432',
                'license_number' => 'SIM-A-TERKONFIRMASI',
                'availability_status' => 'available',
                'admin_notes' => 'Kontak diperbarui',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('drivers', [
            'id' => $driver->id,
            'name' => 'Budi Baru',
            'whatsapp' => '081298765432',
            'license_number' => 'SIM-A-TERKONFIRMASI',
        ]);

        $this->get(route('admin.drivers.show', $driver))
            ->assertOk()
            ->assertViewHas('bookings', fn ($bookings): bool => $bookings->total() === 1)
            ->assertSee($booking->reference)
            ->assertSee('Budi Baru');
    }

    public function test_driver_with_booking_history_cannot_be_deleted(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $driver = Driver::query()->create([
            'name' => 'Budi Berjadwal',
            'whatsapp' => '081234567890',
            'availability_status' => 'available',
        ]);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        Pricing::query()->where('car_id', $car->id)->update(['driver_daily_price' => 500000]);
        $booking = app(BookingService::class)->create([
            'car_id' => $car->id,
            'service_type' => 'with_driver',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->addDay()->toDateString(),
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => 'Pelanggan Uji',
            'customer_whatsapp' => '081234567890',
        ])['booking'];
        $booking->update([
            'status' => BookingStatus::Confirmed,
            'driver_id' => $driver->id,
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.drivers.show', $driver))
            ->delete(route('admin.drivers.destroy', $driver))
            ->assertRedirectBackWithErrors([
                'driver' => 'Driver memiliki riwayat penugasan. Ubah status menjadi tidak tersedia agar riwayat tetap tersimpan.',
            ]);

        $this->assertDatabaseHas('drivers', ['id' => $driver->id]);
        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'driver_id' => $driver->id]);
    }

    public function test_admin_cannot_save_driver_whatsapp_without_a_valid_digit_number(): void
    {
        $driver = Driver::query()->create([
            'name' => 'Budi Uji',
            'whatsapp' => '081234567890',
            'availability_status' => 'available',
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.drivers.show', $driver))
            ->put(route('admin.drivers.update', $driver), [
                'name' => $driver->name,
                'whatsapp' => '12345678',
                'license_number' => null,
                'availability_status' => 'available',
                'admin_notes' => null,
            ])
            ->assertRedirectBackWithErrors([
                'whatsapp' => 'Masukkan nomor WhatsApp yang valid.',
            ]);

        $this->assertDatabaseHas('drivers', [
            'id' => $driver->id,
            'whatsapp' => '081234567890',
        ]);
    }

    public function test_making_assigned_driver_unavailable_warns_and_activity_log_redacts_pii(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $driver = Driver::query()->create([
            'name' => 'Budi Berjadwal',
            'whatsapp' => '081234567890',
            'license_number' => 'SIM-RAHASIA-123',
            'availability_status' => 'available',
            'admin_notes' => 'Catatan rahasia',
        ]);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        Pricing::query()->where('car_id', $car->id)->update(['driver_daily_price' => 500000]);
        $booking = app(BookingService::class)->create([
            'car_id' => $car->id,
            'service_type' => 'with_driver',
            'pickup_date' => today()->addDay()->toDateString(),
            'return_date' => today()->addDays(2)->toDateString(),
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => 'Pelanggan Uji',
            'customer_whatsapp' => '081234567890',
        ])['booking'];
        $booking->update(['status' => BookingStatus::Confirmed, 'driver_id' => $driver->id]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->put(route('admin.drivers.update', $driver), [
                'name' => $driver->name,
                'whatsapp' => $driver->whatsapp,
                'license_number' => $driver->license_number,
                'availability_status' => 'unavailable',
                'admin_notes' => $driver->admin_notes,
            ])
            ->assertRedirect()
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'masih ditugaskan pada 1 booking'));

        $log = ActivityLog::query()->where('event', 'driver.updated')->latest('id')->firstOrFail();
        $encoded = json_encode($log->properties);
        $this->assertStringNotContainsString('SIM-RAHASIA-123', $encoded);
        $this->assertStringNotContainsString('081234567890', $encoded);
        $this->assertStringNotContainsString('Catatan rahasia', $encoded);
    }
}
