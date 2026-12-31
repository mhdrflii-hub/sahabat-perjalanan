<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Car;
use App\Models\Customer;
use App\Models\CarMaintenancePeriod;
use App\Models\User;
use App\Enums\PaymentStatus;
use App\Models\Payment;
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

    public function test_guest_can_create_a_booking_and_view_its_session_protected_confirmation(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();

        $response = $this->post(route('bookings.store'), $this->bookingData($car));
        $booking = Booking::query()->firstOrFail();

        $response->assertRedirectToRoute('bookings.created', $booking->reference);
        $response->assertSessionHas('booking_confirmation_reference', $booking->reference);
        $response->assertSessionMissing('tracking_token');
        $this->assertDatabaseHas('bookings', [
            'reference' => $booking->reference,
            'status' => BookingStatus::PendingReview->value,
            'total_price' => 400000,
        ]);
        $this->assertSame('6281234567890', $booking->customer_whatsapp);
        $this->assertMatchesRegularExpression('/^SP-\d{8}-\d{3,}-[A-Z0-9]{4}$/', $booking->reference);
        $this->assertSame(64, strlen($booking->tracking_token_hash));

        $this->get(route('bookings.created', $booking->reference))
            ->assertOk()
            ->assertSee('Permintaan Booking Berhasil Dikirim!')
            ->assertSee($booking->reference)
            ->assertSee('Menunggu konfirmasi admin')
            ->assertDontSee('Token pelacakan privat');
    }

    public function test_booking_form_redirects_to_vehicle_details_when_no_service_rate_is_available(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'alphard-g')->firstOrFail();
        $car->pricing()->update([
            'daily_price' => null,
            'weekly_price' => null,
            'monthly_price' => null,
        ]);

        $this->get(route('bookings.create', $car))
            ->assertRedirectToRoute('vehicles.show', $car);

        $this->get(route('vehicles.show', $car))
            ->assertOk()
            ->assertSee('Hubungi Admin untuk Informasi Harga')
            ->assertDontSee('name="car_id"', false);
    }

    public function test_booking_estimate_returns_current_server_pricing_and_breakdown(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();

        $this->getJson(route('bookings.estimate', [
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->addDays(2)->toDateString(),
        ]))
            ->assertOk()
            ->assertJsonPath('car_name', 'Avanza Grand AT')
            ->assertJsonPath('days', 2)
            ->assertJsonPath('total', 800000)
            ->assertJsonPath('items.0.unit', 'daily')
            ->assertJsonPath('items.0.quantity', 2)
            ->assertJsonPath('items.0.unit_price', 400000);
    }

    public function test_booking_form_offers_whatsapp_consultation_when_driver_rates_are_missing(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();

        $this->get(route('bookings.create', $car))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex,nofollow">', false)
            ->assertSee('Tanyakan Tarif Dengan Driver')
            ->assertSee('data-booking-estimate', false)
            ->assertSee('data-estimate-url="'.route('bookings.estimate').'"', false);
    }

    public function test_booking_estimate_rejects_an_unavailable_driver_rate_with_an_indonesian_message(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();

        $this->getJson(route('bookings.estimate', [
            'car_id' => $car->id,
            'service_type' => 'with_driver',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->toDateString(),
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'return_date' => 'Tarif untuk layanan atau durasi ini belum tersedia. Silakan hubungi admin.',
            ]);
    }

    public function test_booking_estimate_rejects_a_return_date_before_pickup(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();

        $this->getJson(route('bookings.estimate', [
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->addDays(2)->toDateString(),
            'return_date' => today()->addDay()->toDateString(),
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'return_date' => 'Tanggal pengembalian tidak boleh sebelum tanggal pengambilan.',
            ]);
    }

    public function test_booking_confirmation_displays_the_saved_pricing_snapshot(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $result = app(BookingService::class)->create($this->bookingData($car));
        $booking = $result['booking'];
        $trackingToken = $result['tracking_token'];
        $booking->forceFill(['total_price' => 999999])->save();

        $this->withSession(['booking_tracking_tokens' => [$booking->reference => $trackingToken]])
            ->get(route('bookings.created', $booking->reference))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex,nofollow">', false)
            ->assertSee('Estimasi total biaya')
            ->assertSee('Rp400.000')
            ->assertDontSee('Rp999.999')
            ->assertSee('Tanggal ditahan sementara sampai')
            ->assertSee('Pengajuan booking belum merupakan konfirmasi sewa.');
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
            ->assertSee('DENGAN DRIVER')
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

        $response->assertRedirectToRoute('bookings.created', $booking->reference);
        $this->get(route('bookings.created', $booking->reference))
            ->assertOk()
            ->assertSee('Estimasi total biaya · Dengan Driver')
            ->assertSee('Mingguan × 1 · Rp3.500.000 per paket')
            ->assertSee('Rp3.500.000');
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

    public function test_public_booking_tracking_page_is_available(): void
    {
        $this->get('/lacak-booking')->assertOk()->assertSee('SP-20261231-001-AB12');
        $this->post('/lacak-booking', [])->assertSessionHasErrors(['reference', 'whatsapp']);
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

    public function test_booking_confirmation_requires_a_matching_session_reference(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create($this->bookingData($car))['booking'];

        $this->get(route('bookings.created', $booking->reference))
            ->assertRedirectToRoute('booking.track')
            ->assertSessionHas('track_error');
        $this->get(route('bookings.created', ['reference' => $booking->reference, 'token' => 'salah']))
            ->assertRedirectToRoute('booking.track');
    }

    public function test_booking_references_increment_by_jakarta_creation_date(): void
    {
        $this->travelTo(Carbon::parse('2026-12-22 23:59:00', 'Asia/Jakarta'));
        $this->seed(CarSeeder::class);
        $cars = Car::query()
            ->whereIn('slug', ['avanza-grand-at', 'pajero-new-at', 'fortuner-gr-at'])
            ->orderBy('id')
            ->get();

        $firstBooking = app(BookingService::class)->create($this->bookingData($cars[0]))['booking'];
        $secondBooking = app(BookingService::class)->create($this->bookingData($cars[1]))['booking'];
        $this->travel(2)->minutes();
        $nextDayBooking = app(BookingService::class)->create($this->bookingData($cars[2]))['booking'];

        $this->assertMatchesRegularExpression('/^SP-20261222-001-[A-Z0-9]{4}$/', $firstBooking->reference);
        $this->assertMatchesRegularExpression('/^SP-20261222-002-[A-Z0-9]{4}$/', $secondBooking->reference);
        $this->assertMatchesRegularExpression('/^SP-20261223-001-[A-Z0-9]{4}$/', $nextDayBooking->reference);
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
                'customer_whatsapp' => '02123456789',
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
    public function test_booking_saves_optional_social_and_required_emergency_contact(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();

        $this->post(route('bookings.store'), $this->bookingData($car, [
            'customer_instagram' => '@penyewa.uji',
            'customer_tiktok' => 'https://tiktok.com/@penyewa_uji',
            'emergency_contact_name' => 'Kakak Penyewa',
            'emergency_contact_relation' => 'Saudara kandung',
            'emergency_contact_phone' => '0813 9999 8888',
        ]))->assertSessionHasNoErrors();

        $booking = Booking::query()->firstOrFail();
        $this->assertSame('penyewa.uji', $booking->customer_instagram);
        $this->assertSame('penyewa_uji', $booking->customer_tiktok);
        $this->assertSame('Kakak Penyewa', $booking->emergency_contact_name);
        $this->assertSame('Saudara kandung', $booking->emergency_contact_relation);
        $this->assertSame('6281399998888', $booking->emergency_contact_phone);
    }

    public function test_return_day_is_free_for_next_booking(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        app(BookingService::class)->create($this->bookingData($car, [
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->addDays(2)->toDateString(),
        ]));
        $this->post(route('bookings.store'), $this->bookingData($car, [
            'pickup_date' => today()->addDays(2)->toDateString(),
            'return_date' => today()->addDays(3)->toDateString(),
        ]))->assertRedirect();
        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_availability_is_half_open_in_both_directions_and_admin_can_confirm_both(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        // Booking belakangan dibuat lebih dulu: 3-5, lalu 1-3 harus sah.
        $later = app(BookingService::class)->create($this->bookingData($car, [
            'pickup_date' => today()->addDays(3)->toDateString(),
            'return_date' => today()->addDays(5)->toDateString(),
        ]))['booking'];
        $earlier = app(BookingService::class)->create($this->bookingData($car, [
            'pickup_date' => today()->addDay()->toDateString(),
            'return_date' => today()->addDays(3)->toDateString(),
        ]))['booking'];
        $admin = User::factory()->create(['role' => 'admin']);
        foreach ([$earlier, $later] as $booking) {
            $this->actingAs($admin)->put(route('admin.bookings.status', $booking), [
                'status' => BookingStatus::Confirmed->value,
            ])->assertRedirect(route('admin.bookings.show', $booking));
            $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'status' => BookingStatus::Confirmed->value]);
        }
        // Hari yang sama tetap terblokir.
        $this->assertFalse(app(AvailabilityService::class)->isAvailable(
            $car->id, today()->addDays(3), today()->addDays(3),
        ));
    }

    public function test_maintenance_starting_on_return_day_does_not_block_booking(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        CarMaintenancePeriod::query()->create([
            'car_id' => $car->id,
            'start_date' => today()->addDays(2)->toDateString(),
            'end_date' => today()->addDays(4)->toDateString(),
            'unit_count' => 1,
        ]);
        $this->assertTrue(app(AvailabilityService::class)->isAvailable(
            $car->id, today(), today()->addDays(2),
        ));
    }

    public function test_booking_without_emergency_contact_is_rejected(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $this->from(route('bookings.create', $car))
            ->post(route('bookings.store'), $this->bookingData($car, [
                'emergency_contact_name' => '',
                'emergency_contact_relation' => '',
                'emergency_contact_phone' => '',
            ]))
            ->assertRedirectBackWithErrors(['emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_phone']);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_partial_emergency_contact_is_rejected(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $this->from(route('bookings.create', $car))
            ->post(route('bookings.store'), $this->bookingData($car, [
                'emergency_contact_name' => 'Ibu',
                'emergency_contact_relation' => '',
                'emergency_contact_phone' => '',
            ]))
            ->assertRedirectBackWithErrors(['emergency_contact_relation', 'emergency_contact_phone']);
    }

    public function test_emergency_contact_cannot_use_renter_number_and_booking_links_saved_customer(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $customer = Customer::query()->create([
            'name' => 'Pelanggan Uji', 'whatsapp' => '081234567890',
            'emergency_contact_name' => 'Lama', 'emergency_contact_relation' => 'Ayah',
            'emergency_contact_phone' => '6281200000000',
        ]);
        $this->from(route('bookings.create', $car))
            ->post(route('bookings.store'), $this->bookingData($car, [
                'emergency_contact_phone' => '081234567890',
            ]))->assertRedirectBackWithErrors(['emergency_contact_phone']);
        $this->post(route('bookings.store'), $this->bookingData($car, [
            'customer_instagram' => '@baru.uji',
        ]))->assertSessionHasNoErrors();
        $booking = Booking::query()->firstOrFail();
        $this->assertSame($customer->id, $booking->customer_id);
        // Booking publik hanya menaut; data pelanggan tersimpan tidak ditimpa
        // sebelum admin memverifikasi.
        $this->assertNull($customer->fresh()->instagram);
        $this->assertSame('Lama', $customer->fresh()->emergency_contact_name);
        $this->assertSame('6281200000000', $customer->fresh()->emergency_contact_phone);
    }

    public function test_expired_hold_label_without_scheduler(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create($this->bookingData($car))['booking'];
        $booking->update(['expires_at' => now()->subMinute()]);
        $this->assertSame('Kedaluwarsa', $booking->fresh()->customerStatusLabel());
        $booking->update([
            'status' => \App\Enums\BookingStatus::PaymentVerification,
            'expires_at' => null,
        ]);
        $this->assertSame('Kedaluwarsa', $booking->fresh()->customerStatusLabel());
        $this->assertSame(
            \App\Enums\BookingStatus::Expired,
            $booking->fresh()->effectiveStatus(),
        );
    }

    public function test_double_submit_with_same_idempotency_key_creates_one_booking(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $car->update(['unit_count' => 2]);

        $form = $this->get(route('bookings.create', $car))->assertOk();
        $this->assertSame(1, preg_match('/name="idempotency_key" value="([^"]+)"/', $form->getContent(), $matches));
        $data = $this->bookingData($car, ['idempotency_key' => $matches[1]]);

        $first = $this->post(route('bookings.store'), $data);
        $booking = Booking::query()->firstOrFail();
        $first->assertRedirectToRoute('bookings.created', $booking->reference);

        // Tab kedua/retry dengan kunci yang sama: bukan booking baru.
        $this->post(route('bookings.store'), $data)
            ->assertRedirectToRoute('bookings.created', $booking->reference);
        $this->assertDatabaseCount('bookings', 1);
    }

    public function test_tracking_hides_locations_and_shows_return_duration_and_payment_status(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create($this->bookingData($car, [
            'pickup_location' => 'Jl. Rahasia Pengambilan No. 1',
            'return_location' => 'Jl. Rahasia Pengembalian No. 2',
            'return_date' => today()->addDays(2)->toDateString(),
        ]))['booking'];

        $this->post('/lacak-booking', [
            'reference' => $booking->reference,
            'whatsapp' => '081234567890',
        ])->assertOk()
            ->assertSee($booking->reference)
            ->assertSee('Tanggal pengembalian')
            ->assertSee('2 hari')
            ->assertSee('Status pembayaran')
            ->assertSee('Belum dibayar')
            ->assertDontSee('Jl. Rahasia Pengambilan No. 1')
            ->assertDontSee('Jl. Rahasia Pengembalian No. 2');
    }

    public function test_pickup_date_more_than_one_year_ahead_is_rejected(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $pickup = today()->addYear()->addDay();

        $this->post(route('bookings.store'), $this->bookingData($car, [
            'pickup_date' => $pickup->toDateString(),
            'return_date' => $pickup->addDay()->toDateString(),
        ]))->assertSessionHasErrors([
            'pickup_date' => 'Tanggal pengambilan maksimal 1 tahun dari hari ini. Untuk jadwal lebih jauh, silakan hubungi admin.',
        ]);
        $this->assertDatabaseCount('bookings', 0);

        $this->getJson(route('bookings.estimate', [
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => $pickup->toDateString(),
            'return_date' => $pickup->addDay()->toDateString(),
        ]))->assertUnprocessable()->assertJsonValidationErrors('pickup_date');
    }

    public function test_payment_label_uses_latest_payment_and_expired_hold_is_not_contradictory(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create($this->bookingData($car))['booking'];
        Payment::query()->create(['booking_id' => $booking->id, 'amount' => 400000, 'status' => PaymentStatus::Rejected]);
        Payment::query()->create(['booking_id' => $booking->id, 'amount' => 400000, 'status' => PaymentStatus::Pending]);

        // Relasi dimuat urutan lama -> baru; label harus dari yang terbaru.
        $loaded = Booking::query()->with('payments')->findOrFail($booking->id);
        $this->assertSame('Menunggu verifikasi pembayaran', $loaded->customerPaymentStatusLabel());

        $booking->update(['expires_at' => now()->subMinute()]);
        $expired = Booking::query()->with('payments')->findOrFail($booking->id);
        $this->assertSame('Tidak ada pembayaran yang perlu dilakukan', $expired->customerPaymentStatusLabel());
    }

    public function test_submit_for_car_deactivated_mid_form_redirects_to_fleet_with_input_preserved(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $car->update(['is_active' => false]);

        $this->post(route('bookings.store'), $this->bookingData($car))
            ->assertRedirectToRoute('vehicles.index')
            ->assertSessionHas('booking_error')
            ->assertSessionHasInput('customer_name', 'Pelanggan Uji');
        $this->assertDatabaseCount('bookings', 0);

        $this->get(route('bookings.create', $car))
            ->assertRedirectToRoute('vehicles.index')
            ->assertSessionHas('booking_error');
    }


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
            'emergency_contact_name' => 'Keluarga Pelanggan Uji',
            'emergency_contact_relation' => 'Saudara kandung',
            'emergency_contact_phone' => '081398765432',
            'requirements_confirmed' => '1',
        ], $overrides);
    }
}
