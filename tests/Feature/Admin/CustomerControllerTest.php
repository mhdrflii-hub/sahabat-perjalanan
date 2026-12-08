<?php

namespace Tests\Feature\Admin;

use App\Models\Car;
use App\Models\User;
use App\Services\BookingService;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_one_customer_with_all_booking_history(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $customer = [
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => 'Pelanggan Lama',
            'customer_whatsapp' => '081234567890',
            'customer_email' => 'pelanggan@example.test',
        ];
        $previousBooking = app(BookingService::class)->create([
            ...$customer,
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->toDateString(),
        ]);
        $latestBooking = app(BookingService::class)->create([
            ...$customer,
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->addDays(2)->toDateString(),
            'return_date' => today()->addDays(2)->toDateString(),
            'customer_name' => 'Nama Terbaru',
        ])['booking'];
        $admin = User::factory()->create(['role' => 'admin']);

        $this->get(route('admin.customers.index'))
            ->assertRedirect(route('admin.login'));

        $this->actingAs($admin)
            ->get(route('admin.customers.index'))
            ->assertOk()
            ->assertViewHas('customers', function ($customers): bool {
                return $customers->total() === 1
                    && $customers->first()->customer_name === 'Nama Terbaru'
                    && (int) $customers->first()->customer_booking_count === 2;
            });

        $this->get(route('admin.customers.show', $latestBooking))
            ->assertOk()
            ->assertViewHas('bookings', fn ($bookings): bool => $bookings->total() === 2)
            ->assertSee($previousBooking['booking']->reference)
            ->assertSee($latestBooking->reference)
            ->assertSee('Nama Terbaru');
    }
}
