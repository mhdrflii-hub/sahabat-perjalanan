<?php

namespace Tests\Feature\Admin;

use App\Models\Car;
use App\Models\Customer;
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

    public function test_admin_can_save_customer_social_and_emergency_contact(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.customers.store'), [
            'name' => 'Penyewa Uji',
            'whatsapp' => '081234567890',
            'instagram' => '@penyewa.uji',
            'tiktok' => '@penyewa_uji',
            'emergency_contact_name' => 'Ibu Penyewa',
            'emergency_contact_relation' => 'Ibu',
            'emergency_contact_phone' => '0813 9999 8888',
        ])->assertSessionHasNoErrors();

        $customer = Customer::query()->firstOrFail();
        $this->assertSame('penyewa.uji', $customer->instagram);
        $this->assertSame('penyewa_uji', $customer->tiktok);
        $this->assertSame('Ibu Penyewa', $customer->emergency_contact_name);
        $this->assertSame('Ibu', $customer->emergency_contact_relation);
        $this->assertSame('6281399998888', $customer->emergency_contact_phone);

        $this->actingAs($admin)->get(route('admin.customers.show', $customer))
            ->assertOk()
            ->assertSee('https://instagram.com/penyewa.uji')
            ->assertSee('https://tiktok.com/@penyewa_uji')
            ->assertSee('Ibu Penyewa');
    }
}
