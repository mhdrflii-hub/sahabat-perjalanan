<?php

namespace Tests\Feature\Admin;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Car;
use App\Models\Driver;
use App\Models\Payment;
use App\Models\Pricing;
use App\Models\User;
use App\Services\BookingService;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_admin_booking_list(): void
    {
        $this->get(route('admin.bookings.index'))
            ->assertRedirect(route('admin.login'));
    }

    public function test_non_admin_user_is_forbidden_from_dashboard(): void
    {
        $user = User::factory()->create(['role' => 'customer']);

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_admin_can_confirm_booking_for_pay_on_site(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create([
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->toDateString(),
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => 'Pelanggan Admin Uji',
            'customer_whatsapp' => '081234567890',
        ])['booking'];
        $booking->admin_note = 'Catatan admin sebelumnya.';
        $booking->admin_note_history = 'Catatan admin sebelumnya.';
        $booking->save();
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->put(route('admin.bookings.status', $booking), [
            'status' => BookingStatus::Confirmed->value,
        ]);

        $response->assertRedirect(route('admin.bookings.show', $booking));
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Confirmed->value,
            'admin_note' => 'Catatan admin sebelumnya.',
            'admin_note_history' => 'Catatan admin sebelumnya.',
        ]);
    }

    public function test_admin_status_update_appends_new_note_without_losing_existing_history(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create([
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->toDateString(),
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => 'Pelanggan Admin Uji',
            'customer_whatsapp' => '081234567890',
        ])['booking'];
        $previousNote = str_repeat('Riwayat status sebelumnya. ', 12);
        $newNote = 'Pengajuan ditolak karena jadwal tidak tersedia.';
        $booking->admin_note = $previousNote;
        $booking->save();
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->put(route('admin.bookings.status', $booking), [
            'status' => BookingStatus::Rejected->value,
            'admin_note' => $newNote,
        ]);

        $response->assertRedirect(route('admin.bookings.show', $booking));
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Rejected->value,
            'admin_note' => $newNote,
            'admin_note_history' => $previousNote."\n\n".$newNote,
        ]);

        $this->get(route('admin.bookings.show', $booking))
            ->assertOk()
            ->assertSee('Riwayat catatan admin')
            ->assertSee($previousNote)
            ->assertSee($newNote);
    }

    public function test_admin_confirms_booking_directly_for_pay_on_site_and_records_payment(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create([
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->toDateString(),
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => 'Pelanggan Admin Uji',
            'customer_whatsapp' => '081234567890',
        ])['booking'];
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->put(route('admin.bookings.status', $booking), [
            'status' => BookingStatus::Confirmed->value,
        ]);

        $response->assertRedirect(route('admin.bookings.show', $booking));
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Confirmed->value,
        ]);

        $this->put(route('admin.bookings.payment-received', $booking))
            ->assertRedirect(route('admin.bookings.show', $booking));
        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'proof_path' => null,
            'status' => PaymentStatus::Verified->value,
        ]);
    }

    public function test_admin_cannot_confirm_booking_from_payment_verification_status(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create([
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->toDateString(),
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => 'Pelanggan Verifikasi',
            'customer_whatsapp' => '081234567890',
        ])['booking'];
        $booking->status = BookingStatus::PaymentVerification;
        $booking->save();
        $payment = Payment::query()->create([
            'booking_id' => $booking->id,
            'amount' => $booking->total_price,
            'proof_path' => 'proofs/pending-proof.jpg',
            'status' => PaymentStatus::Pending,
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.bookings.show', $booking))
            ->assertOk()
            ->assertDontSee('Perbarui status booking')
            ->assertDontSee('<option value="confirmed">', false);

        $this->from(route('admin.bookings.show', $booking))
            ->put(route('admin.bookings.status', $booking), [
                'status' => BookingStatus::Confirmed->value,
            ])
            ->assertRedirectBackWithErrors(['status']);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::PaymentVerification->value,
        ]);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Pending->value,
        ]);
    }

    public function test_admin_cannot_approve_booking_after_its_hold_expires_before_scheduler_runs(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create([
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->toDateString(),
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => 'Pelanggan Kedaluwarsa',
            'customer_whatsapp' => '081234567890',
        ])['booking'];
        $this->travel(25)->hours();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.bookings.show', $booking))
            ->put(route('admin.bookings.status', $booking), [
                'status' => BookingStatus::AwaitingPayment->value,
            ])
            ->assertRedirectBackWithErrors([
                'status' => 'Masa penahanan booking telah berakhir dan booking telah kedaluwarsa.',
            ]);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Expired->value,
        ]);
        $this->assertSame(
            [
                'before' => ['status' => BookingStatus::PendingReview->value],
                'after' => ['status' => BookingStatus::Expired->value],
            ],
            ActivityLog::query()
                ->where('event', 'booking.expired')
                ->where('subject_id', $booking->id)
                ->firstOrFail()
                ->properties,
        );
    }

    public function test_admin_booking_details_render_separate_status_controls(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create([
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->toDateString(),
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => 'Pelanggan Detail',
            'customer_whatsapp' => '081234567890',
        ])['booking'];
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.bookings.show', $booking))
            ->assertOk()
            ->assertSee('Perbarui status booking')
            ->assertSee('Snapshot harga saat booking')
            ->assertSee('Riwayat pembayaran')
            ->assertDontSee('Penugasan Driver');
    }

    public function test_admin_cannot_assign_one_driver_to_overlapping_bookings(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $cars = Car::query()->whereIn('slug', ['avanza-grand-at', 'yaris-at'])->orderBy('id')->get();
        Pricing::query()->whereIn('car_id', $cars->pluck('id'))->update(['driver_daily_price' => 500000]);
        $bookings = $cars->map(function (Car $car): Booking {
            $booking = app(BookingService::class)->create([
                'car_id' => $car->id,
                'service_type' => 'with_driver',
                'pickup_date' => today()->toDateString(),
                'return_date' => today()->addDay()->toDateString(),
                'pickup_location' => 'Sawangan, Depok',
                'return_location' => 'Sawangan, Depok',
                'customer_name' => 'Pelanggan Pembayaran',
                'customer_whatsapp' => '081234567890',
            ])['booking'];
            $booking->status = BookingStatus::Confirmed;
            $booking->save();

            return $booking;
        });
        $driver = Driver::query()->create([
            'name' => 'Driver Uji',
            'whatsapp' => '081234567890',
            'availability_status' => 'available',
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->put(route('admin.bookings.driver', $bookings[0]), ['driver_id' => $driver->id])
            ->assertRedirect();
        $response = $this->from(route('admin.bookings.show', $bookings[1]))
            ->put(route('admin.bookings.driver', $bookings[1]), ['driver_id' => $driver->id]);

        $response->assertRedirectBackWithErrors(['driver_id']);
        $this->assertDatabaseHas('bookings', [
            'id' => $bookings[0]->id,
            'driver_id' => $driver->id,
        ]);
        $this->assertDatabaseHas('bookings', [
            'id' => $bookings[1]->id,
            'driver_id' => null,
        ]);
    }
}
