<?php

namespace Tests\Feature\Admin;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Car;
use App\Models\Payment;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_uploads_private_proof_and_admin_verification_confirms_booking(): void
    {
        Storage::fake('private');
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        [$booking, $trackingToken] = $this->createAwaitingPaymentBooking();

        $response = $this->post(route('payments.store', $booking->reference), [
            'tracking_token' => $trackingToken,
            'proof' => UploadedFile::fake()->image('transfer.png'),
        ]);
        $payment = Payment::query()->firstOrFail();

        $response->assertRedirect(route('bookings.created', $booking->reference));
        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'amount' => $booking->total_price,
            'status' => PaymentStatus::Pending->value,
        ]);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::PaymentVerification->value,
        ]);
        Storage::disk('private')->assertExists($payment->proof_path);

        $this->get(route('admin.payments.proof', $payment))
            ->assertRedirect(route('admin.login'));

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->get(route('admin.payments.proof', $payment))
            ->assertOk();

        $this->actingAs($admin)
            ->put(route('admin.payments.verify', $payment))
            ->assertRedirect(route('admin.payments.index'));

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Verified->value,
            'verified_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Confirmed->value,
        ]);

        $this->get(route('admin.payments.index', [
            'status' => PaymentStatus::Verified->value,
            'search' => $booking->reference,
        ]))
            ->assertOk()
            ->assertSee('Transfer manual')
            ->assertSee($payment->created_at->format('d/m/Y H:i'))
            ->assertSee('Terverifikasi');
    }

    public function test_payment_proof_requires_the_private_booking_token(): void
    {
        Storage::fake('private');
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        [$booking] = $this->createAwaitingPaymentBooking();

        $response = $this->post(route('payments.store', $booking->reference), [
            'tracking_token' => str_repeat('x', 64),
            'proof' => UploadedFile::fake()->image('transfer.png'),
        ]);

        $response->assertNotFound();
        $this->assertDatabaseCount('payments', 0);
        Storage::disk('private')->assertEmpty();
    }

    public function test_customer_cannot_upload_proof_after_booking_hold_expires(): void
    {
        Storage::fake('private');
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        [$booking, $trackingToken] = $this->createAwaitingPaymentBooking();
        $this->travel(24)->hours();

        $response = $this->from(route('bookings.tracking-form'))
            ->post(route('payments.store', $booking->reference), [
                'tracking_token' => $trackingToken,
                'proof' => UploadedFile::fake()->image('transfer.png'),
            ]);

        $response->assertRedirectBackWithErrors([
            'proof' => 'Masa penahanan booking telah berakhir. Silakan buat booking baru.',
        ]);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Expired->value,
        ]);
        $this->assertDatabaseCount('payments', 0);
        Storage::disk('private')->assertEmpty();
    }

    public function test_admin_cannot_verify_payment_after_booking_hold_expires(): void
    {
        Storage::fake('private');
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        [$booking, $trackingToken] = $this->createAwaitingPaymentBooking();
        $this->post(route('payments.store', $booking->reference), [
            'tracking_token' => $trackingToken,
            'proof' => UploadedFile::fake()->image('transfer.png'),
        ]);
        $payment = Payment::query()->firstOrFail();
        $this->travel(25)->hours();
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)
            ->from(route('admin.payments.index'))
            ->put(route('admin.payments.verify', $payment));

        $response->assertRedirectBackWithErrors([
            'payment' => 'Masa penahanan booking telah berakhir. Silakan buat booking baru.',
        ]);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Expired->value,
            'verified_by' => null,
            'verified_at' => null,
        ]);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Expired->value,
        ]);
    }

    public function test_admin_cannot_verify_payment_when_vehicle_is_no_longer_available(): void
    {
        Storage::fake('private');
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        [$booking, $trackingToken] = $this->createAwaitingPaymentBooking();
        $this->post(route('payments.store', $booking->reference), [
            'tracking_token' => $trackingToken,
            'proof' => UploadedFile::fake()->image('transfer.png'),
        ]);
        $payment = Payment::query()->firstOrFail();
        Booking::query()->create([
            'reference' => 'SP-CONFLICT01',
            'car_id' => $booking->car_id,
            'service_type' => 'self_drive',
            'pickup_date' => $booking->pickup_date,
            'return_date' => $booking->return_date,
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => 'Pelanggan Bentrok',
            'customer_whatsapp' => '081234567890',
            'status' => BookingStatus::Confirmed,
            'total_price' => $booking->total_price,
            'pricing_snapshot' => $booking->pricing_snapshot,
            'tracking_token_hash' => hash('sha256', 'conflicting-booking-token'),
            'expires_at' => now()->addDay(),
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)
            ->from(route('admin.payments.index'))
            ->put(route('admin.payments.verify', $payment));

        $response->assertRedirectBackWithErrors([
            'payment' => 'Kendaraan tidak lagi tersedia pada jadwal tersebut. Pembayaran tidak dapat disetujui.',
        ]);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Pending->value,
            'verified_by' => null,
        ]);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::PaymentVerification->value,
        ]);
    }

    public function test_expiry_command_releases_vehicle_and_blocks_late_verification(): void
    {
        Storage::fake('private');
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        [$booking, $trackingToken] = $this->createAwaitingPaymentBooking();
        $this->post(route('payments.store', $booking->reference), [
            'tracking_token' => $trackingToken,
            'proof' => UploadedFile::fake()->image('transfer.png'),
        ]);
        $payment = Payment::query()->firstOrFail();
        $this->travel(25)->hours();

        $this->artisan('app:expire-bookings')->assertSuccessful();

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Expired->value,
        ]);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Expired->value,
        ]);
        $this->assertSame(
            [
                'before' => ['status' => BookingStatus::PaymentVerification->value],
                'after' => ['status' => BookingStatus::Expired->value],
            ],
            ActivityLog::query()
                ->where('event', 'booking.expired')
                ->where('subject_id', $booking->id)
                ->firstOrFail()
                ->properties,
        );
        $this->assertSame(
            [
                'before' => ['status' => PaymentStatus::Pending->value],
                'after' => ['status' => PaymentStatus::Expired->value],
            ],
            ActivityLog::query()
                ->where('event', 'payment.expired')
                ->where('subject_id', $payment->id)
                ->firstOrFail()
                ->properties,
        );
        $this->assertTrue(app(AvailabilityService::class)->isAvailable(
            $booking->car_id,
            Carbon::parse($booking->pickup_date),
            Carbon::parse($booking->return_date),
        ));

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->from(route('admin.payments.index'))
            ->put(route('admin.payments.verify', $payment))
            ->assertRedirectBackWithErrors([
                'payment' => 'Pembayaran ini tidak sedang menunggu verifikasi.',
            ]);
    }

    public function test_expiry_command_keeps_booking_verified_before_expiration(): void
    {
        Storage::fake('private');
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        [$booking, $trackingToken] = $this->createAwaitingPaymentBooking();
        $this->post(route('payments.store', $booking->reference), [
            'tracking_token' => $trackingToken,
            'proof' => UploadedFile::fake()->image('transfer.png'),
        ]);
        $payment = Payment::query()->firstOrFail();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->put(route('admin.payments.verify', $payment))
            ->assertRedirect(route('admin.payments.index'));
        $this->travel(25)->hours();

        $this->artisan('app:expire-bookings')->assertSuccessful();

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Confirmed->value,
        ]);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Verified->value,
        ]);
    }

    public function test_payment_proof_required_errors_are_in_indonesian(): void
    {
        $response = $this->from(route('bookings.tracking-form'))
            ->post(route('payments.store', 'SP-TEST'), []);

        $response->assertRedirectBackWithErrors([
            'tracking_token' => 'Token pelacakan privat wajib diisi.',
            'proof' => 'Bukti transfer wajib diunggah.',
        ]);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_admin_rejection_keeps_booking_unconfirmed_and_explains_why(): void
    {
        Storage::fake('private');
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        [$booking, $token] = $this->createAwaitingPaymentBooking();
        $booking->admin_note = 'Catatan booking sebelumnya.';
        $booking->save();
        $this->post(route('payments.store', $booking->reference), [
            'tracking_token' => $token,
            'proof' => UploadedFile::fake()->image('transfer.png'),
        ]);
        $payment = Payment::query()->firstOrFail();
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->put(route('admin.payments.reject', $payment), [
            'admin_note' => 'Nominal pada bukti belum sesuai.',
        ]);

        $response->assertRedirect(route('admin.payments.index'));
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Rejected->value,
            'admin_note' => 'Nominal pada bukti belum sesuai.',
        ]);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::AwaitingPayment->value,
            'admin_note' => 'Nominal pada bukti belum sesuai.',
            'admin_note_history' => "Catatan booking sebelumnya.\n\nNominal pada bukti belum sesuai.",
        ]);
    }

    /**
     * @return array{Booking, string}
     */
    private function createAwaitingPaymentBooking(): array
    {
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $result = app(BookingService::class)->create([
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->toDateString(),
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => 'Pelanggan Pembayaran',
            'customer_whatsapp' => '081234567890',
        ]);
        $result['booking']->status = BookingStatus::AwaitingPayment;
        $result['booking']->save();

        return [$result['booking'], $result['tracking_token']];
    }
}
