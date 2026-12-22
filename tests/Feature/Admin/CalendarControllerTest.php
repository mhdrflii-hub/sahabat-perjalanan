<?php

namespace Tests\Feature\Admin;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Car;
use App\Models\CarMaintenancePeriod;
use App\Models\User;
use App\Services\BookingService;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_calendar_shows_capacity_after_booking_and_maintenance(): void
    {
        $this->travelTo('2030-07-14 10:00:00');
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $car->update(['unit_count' => 2]);
        $booking = $this->createBooking($car, '2030-07-15', '2030-07-16');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.calendar.maintenance.store'), [
                'car_id' => $car->id,
                'start_date' => '2030-07-15',
                'end_date' => '2030-07-16',
                'unit_count' => 1,
                'note' => 'Servis berkala',
            ])
            ->assertRedirect(route('admin.calendar.index', ['month' => '2030-07']));

        $this->get(route('admin.calendar.index', ['month' => '2030-07']))
            ->assertOk()
            ->assertSee('2 unit')
            ->assertSee('0/2')
            ->assertSee('Servis berkala');

        $period = CarMaintenancePeriod::query()
            ->where('car_id', $car->id)
            ->whereDate('start_date', '2030-07-15')
            ->firstOrFail();
        $this->assertSame('2030-07-16', $period->end_date->toDateString());
        $this->assertSame(1, $period->unit_count);
        $this->assertModelExists($booking['booking']);
    }

    public function test_admin_cannot_schedule_maintenance_beyond_remaining_capacity(): void
    {
        $this->travelTo('2030-07-14 10:00:00');
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $this->createBooking($car, '2030-07-15', '2030-07-15');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->from(route('admin.calendar.index', ['month' => '2030-07']))
            ->actingAs($admin)
            ->post(route('admin.calendar.maintenance.store'), [
                'car_id' => $car->id,
                'start_date' => '2030-07-15',
                'end_date' => '2030-07-15',
                'unit_count' => 1,
            ])
            ->assertRedirect(route('admin.calendar.index', ['month' => '2030-07']))
            ->assertSessionHasErrors('unit_count');

        $this->assertDatabaseCount('car_maintenance_periods', 0);
    }

    public function test_admin_can_delete_maintenance_and_the_action_is_logged(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $period = CarMaintenancePeriod::query()->create([
            'car_id' => $car->id,
            'start_date' => '2030-07-15',
            'end_date' => '2030-07-16',
            'unit_count' => 1,
            'note' => 'Perawatan',
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->delete(route('admin.calendar.maintenance.destroy', $period))
            ->assertRedirect(route('admin.calendar.index', ['month' => '2030-07']));

        $this->assertDatabaseMissing('car_maintenance_periods', ['id' => $period->id]);
        $this->assertDatabaseHas('activity_logs', [
            'event' => 'car.maintenance_deleted',
            'subject_id' => $period->id,
        ]);
    }

    public function test_calendar_routes_require_admin_access(): void
    {
        $this->get(route('admin.calendar.index'))
            ->assertRedirect(route('admin.login'));

        $customer = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)
            ->get(route('admin.calendar.index'))
            ->assertForbidden();
    }

    public function test_public_availability_excludes_personal_booking_data(): void
    {
        $this->travelTo('2030-07-14 10:00:00');
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $this->createBooking($car, '2030-07-15', '2030-07-15', 'Private Test Customer');

        $response = $this->get(route('vehicles.availability', [
            'car' => $car->slug,
            'start_date' => '2030-07-15',
            'end_date' => '2030-07-15',
        ]))->assertOk()
            ->assertJsonPath('car.slug', $car->slug)
            ->assertJsonPath('availability.0.available', false)
            ->assertJsonStructure([
                'car' => ['slug'],
                'availability' => [['date', 'available']],
            ])
            ->assertDontSee('Private Test Customer');
        $response->assertJsonMissingPath('availability.0.status')
            ->assertJsonMissingPath('availability.0.available_units');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control', ''));
    }

    public function test_public_availability_releases_capacity_for_expired_holds_and_cancelled_bookings(): void
    {
        $this->travelTo('2030-07-14 10:00:00');
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = $this->createBooking($car, '2030-07-15', '2030-07-15')['booking'];
        $booking->update(['expires_at' => now()->subMinute()]);

        $this->get(route('vehicles.availability', [
            'car' => $car->slug,
            'start_date' => '2030-07-15',
            'end_date' => '2030-07-15',
        ]))->assertOk()->assertJsonPath('availability.0.available', true);

        $booking->update([
            'expires_at' => now()->addHour(),
            'status' => BookingStatus::Cancelled,
        ]);

        $this->get(route('vehicles.availability', [
            'car' => $car->slug,
            'start_date' => '2030-07-15',
            'end_date' => '2030-07-15',
        ]))->assertOk()->assertJsonPath('availability.0.available', true);
    }

    public function test_public_availability_rejects_ranges_longer_than_90_days(): void
    {
        $this->travelTo('2030-07-14 10:00:00');
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();

        $this->getJson(route('vehicles.availability', [
            'car' => $car->slug,
            'start_date' => today()->toDateString(),
            'end_date' => today()->addDays(91)->toDateString(),
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');
    }

    /**
     * @return array{booking: Booking, tracking_token: string}
     */
    private function createBooking(
        Car $car,
        string $pickupDate,
        string $returnDate,
        string $customerName = 'Calendar Test Customer',
    ): array {
        return app(BookingService::class)->create([
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => $pickupDate,
            'return_date' => $returnDate,
            'pickup_location' => 'Depok',
            'return_location' => 'Depok',
            'customer_name' => $customerName,
            'customer_whatsapp' => '081234567890',
        ]);
    }
}
