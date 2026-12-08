<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Car;
use App\Models\Pricing;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BookingControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_create_a_booking_with_a_private_tracking_token(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();

        $response = $this->post(route('bookings.store'), $this->bookingData($car));
        $booking = Booking::query()->firstOrFail();
        $trackingToken = $response->getSession()->get('tracking_token');

        $response->assertRedirectToRoute('bookings.created', $booking->reference);
        $response->assertSessionHas('tracking_token');
        $this->assertDatabaseHas('bookings', [
            'reference' => $booking->reference,
            'status' => BookingStatus::PendingReview->value,
            'total_price' => 400000,
        ]);
        $this->assertSame(hash('sha256', $trackingToken), $booking->tracking_token_hash);
        $this->assertNotSame($trackingToken, $booking->tracking_token_hash);
        $this->assertSame(64, strlen($trackingToken));

        $this->get(route('bookings.created', $booking->reference))
            ->assertOk()
            ->assertSee($trackingToken);

        $this->post(route('bookings.track'), [
            'reference' => $booking->reference,
            'tracking_token' => $trackingToken,
        ])->assertOk()->assertSee($booking->customer_name);
    }

    public function test_booking_form_redirects_to_vehicle_details_when_no_service_rate_is_available(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'alphard-g')->firstOrFail();

        $this->get(route('bookings.create', $car))
            ->assertRedirectToRoute('vehicles.show', $car);

        $this->get(route('vehicles.show', $car))
            ->assertOk()
            ->assertSee('Hubungi Admin untuk Informasi Harga')
            ->assertDontSee('name="car_id"', false);
    }

    public function test_booking_confirmation_displays_the_saved_pricing_snapshot(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $result = app(BookingService::class)->create($this->bookingData($car));
        $booking = $result['booking'];
        $booking->forceFill(['total_price' => 999999])->save();

        $this->withSession(['tracking_token' => $result['tracking_token']])
            ->get(route('bookings.created', $booking->reference))
            ->assertOk()
            ->assertSee('Estimasi total biaya')
            ->assertSee('Rp400.000')
            ->assertDontSee('Rp999.999')
            ->assertSee('menahan tanggal sementara maksimal 24 jam')
            ->assertSee('secara manual untuk konfirmasi lanjutan');
    }

    public function test_weekly_and_monthly_only_rates_can_be_booked(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'pajero-new-at')->firstOrFail();
        $pricing = Pricing::query()->where('car_id', $car->id)->firstOrFail();
        $pricing->update([
            'daily_price' => null,
            'weekly_price' => 2500000,
            'monthly_price' => 7000000,
        ]);

        $this->get(route('vehicles.show', $car))
            ->assertOk()
            ->assertSee('Booking Sekarang')
            ->assertSee('Rp2.500.000');
        $this->get(route('vehicles.index'))
            ->assertOk()
            ->assertSee('href="'.route('bookings.create', $car).'"', false);
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('href="'.route('bookings.create', $car).'"', false);
        $this->get(route('bookings.create', $car))->assertOk();

        $weeklyResponse = $this->post(route('bookings.store'), $this->bookingData($car, [
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->addDays(7)->toDateString(),
        ]));
        $weeklyBooking = Booking::query()->latest('id')->firstOrFail();

        $weeklyResponse->assertRedirectToRoute('bookings.created', $weeklyBooking->reference);
        $this->assertDatabaseHas('bookings', [
            'id' => $weeklyBooking->id,
            'total_price' => 2500000,
        ]);

        $pricing->update(['weekly_price' => null]);
        $monthlyResponse = $this->post(route('bookings.store'), $this->bookingData($car, [
            'pickup_date' => today()->addDays(10)->toDateString(),
            'return_date' => today()->addDays(40)->toDateString(),
        ]));
        $monthlyBooking = Booking::query()->latest('id')->firstOrFail();

        $monthlyResponse->assertRedirectToRoute('bookings.created', $monthlyBooking->reference);
        $this->assertDatabaseHas('bookings', [
            'id' => $monthlyBooking->id,
            'total_price' => 7000000,
        ]);
    }

    public function test_chauffeur_rates_match_on_vehicle_details_booking_form_and_booking_summary(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        Pricing::query()->where('car_id', $car->id)->update([
            'daily_price' => null,
            'weekly_price' => null,
            'monthly_price' => null,
            'driver_weekly_price' => 3500000,
            'driver_monthly_price' => 9000000,
        ]);

        $this->get(route('vehicles.show', $car))
            ->assertOk()
            ->assertSee('DENGAN SOPIR')
            ->assertSee('Rp3.500.000')
            ->assertSee('Rp9.000.000');
        $this->get(route('bookings.create', $car))
            ->assertOk()
            ->assertSee('Rp3.500.000')
            ->assertSee('Rp9.000.000')
            ->assertSee('<option value="with_driver" selected', false);

        $response = $this->post(route('bookings.store'), $this->bookingData($car, [
            'service_type' => 'with_driver',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->addDays(7)->toDateString(),
        ]));
        $booking = Booking::query()->firstOrFail();
        $trackingToken = $response->getSession()->get('tracking_token');

        $response->assertRedirectToRoute('bookings.created', $booking->reference);
        $this->withSession(['tracking_token' => $trackingToken])
            ->get(route('bookings.created', $booking->reference))
            ->assertOk()
            ->assertSee('Estimasi total biaya · Dengan sopir')
            ->assertSee('Mingguan × 1 · Rp3.500.000 per paket')
            ->assertSee('Rp3.500.000');

        $this->post(route('bookings.track'), [
            'reference' => $booking->reference,
            'tracking_token' => $trackingToken,
        ])
            ->assertOk()
            ->assertSee('Estimasi total biaya · Dengan sopir')
            ->assertSee('Mingguan × 1 · Rp3.500.000 per paket');
    }

    public function test_return_date_cannot_precede_pickup_date_and_shows_an_indonesian_message(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $pickupDate = today()->addDays(4);
        $returnDate = today()->addDays(3);

        $response = $this->from(route('bookings.create', $car))->post(route('bookings.store'), $this->bookingData($car, [
            'pickup_date' => $pickupDate->toDateString(),
            'return_date' => $returnDate->toDateString(),
        ]));

        $response->assertRedirectBackWithErrors([
            'return_date' => 'Tanggal pengembalian tidak boleh sebelum tanggal pengambilan.',
        ]);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_booking_over_365_days_is_rejected_with_an_indonesian_message(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();

        $response = $this->from(route('bookings.create', $car))->post(route('bookings.store'), $this->bookingData($car, [
            'return_date' => today()->addDays(366)->toDateString(),
        ]));

        $response->assertRedirectBackWithErrors([
            'return_date' => 'Durasi sewa tidak boleh melebihi 365 hari.',
        ]);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_tracking_form_required_errors_are_in_indonesian(): void
    {
        $response = $this->from(route('bookings.tracking-form'))
            ->post(route('bookings.track'), []);

        $response->assertRedirectBackWithErrors([
            'reference' => 'Kode booking wajib diisi.',
            'tracking_token' => 'Token pelacakan privat wajib diisi.',
        ]);
    }

    public function test_overlapping_active_booking_is_rejected_without_creating_another_record(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $data = $this->bookingData($car);

        $this->post(route('bookings.store'), $data)->assertRedirect();
        $response = $this->from(route('bookings.create', $car))->post(route('bookings.store'), $data);

        $response->assertRedirectBackWithErrors(['pickup_date']);
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_rejected_booking_does_not_block_the_same_dates(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();

        Booking::query()->create([
            ...$this->bookingData($car),
            'reference' => 'SP-REJECTED01',
            'status' => BookingStatus::Rejected,
            'total_price' => 400000,
            'pricing_snapshot' => ['total' => 400000],
            'tracking_token_hash' => hash('sha256', 'existing-secret'),
        ]);

        $this->post(route('bookings.store'), $this->bookingData($car))
            ->assertRedirect();

        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_tracking_token_is_required_to_view_guest_booking_details(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create($this->bookingData($car))['booking'];

        $this->post(route('bookings.track'), [
            'reference' => $booking->reference,
            'tracking_token' => str_repeat('x', 64),
        ])->assertNotFound();

        $this->get(route('bookings.created', $booking->reference))->assertNotFound();
    }

    public function test_booking_requires_customer_to_accept_self_drive_requirements(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $data = $this->bookingData($car);
        unset($data['requirements_confirmed']);

        $response = $this->from(route('bookings.create', $car))->post(route('bookings.store'), $data);

        $response->assertRedirectBackWithErrors([
            'requirements_confirmed' => 'Anda harus menyetujui persyaratan lepas kunci sebelum konfirmasi.',
        ]);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_booking_rejects_customer_whatsapp_without_a_valid_digit_number(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();

        $this->from(route('bookings.create', $car))
            ->post(route('bookings.store'), $this->bookingData($car, [
                'customer_whatsapp' => '---()',
            ]))
            ->assertRedirectBackWithErrors([
                'customer_whatsapp' => 'Masukkan nomor WhatsApp yang valid.',
            ]);

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_booking_is_not_priced_with_a_missing_driver_rate(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $data = $this->bookingData($car, ['service_type' => 'with_driver']);

        $response = $this->from(route('bookings.create', $car))->post(route('bookings.store'), $data);

        $response->assertRedirectBackWithErrors(['service_type']);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_chauffeur_booking_does_not_require_self_drive_confirmation(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        Pricing::query()->where('car_id', $car->id)->update(['driver_daily_price' => 500000]);
        $data = $this->bookingData($car, ['service_type' => 'with_driver']);
        unset($data['requirements_confirmed']);

        $response = $this->post(route('bookings.store'), $data);
        $booking = Booking::query()->firstOrFail();

        $response->assertRedirectToRoute('bookings.created', $booking->reference);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'service_type' => 'with_driver',
            'total_price' => 500000,
        ]);
    }

    public function test_existing_booking_keeps_its_original_pricing_snapshot(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create($this->bookingData($car))['booking'];

        Pricing::query()->where('car_id', $car->id)->update(['daily_price' => 475000]);
        $this->travel(1)->days();
        app(BookingService::class)->create($this->bookingData($car, [
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->toDateString(),
        ]));

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'total_price' => 400000,
        ]);
        $this->assertSame(400000, $booking->fresh()->pricing_snapshot['total']);
    }

    public function test_expired_review_hold_is_released_by_scheduled_command(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create($this->bookingData($car))['booking'];
        $this->travel(25)->hours();

        $this->artisan('app:expire-bookings')->assertSuccessful();

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Expired->value,
        ]);
        $this->assertTrue(app(AvailabilityService::class)->isAvailable(
            $car->id,
            Carbon::parse($booking->pickup_date),
            Carbon::parse($booking->return_date),
        ));
    }

    /**
     * @param  array<string, int|string>  $overrides
     * @return array<string, int|string>
     */
    private function bookingData(Car $car, array $overrides = []): array
    {
        return array_merge([
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => now()->toDateString(),
            'return_date' => now()->toDateString(),
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => 'Pelanggan Uji',
            'customer_whatsapp' => '081234567890',
            'requirements_confirmed' => '1',
        ], $overrides);
    }
}
