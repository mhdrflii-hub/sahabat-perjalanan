<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\CarMaintenancePeriod;
use App\Models\Customer;
use App\Models\CustomerDocument;
use App\Models\Payment;
use App\Models\Pricing;
use App\Models\User;
use App\Services\BookingService;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AuditRoundNineTest extends TestCase
{
    use RefreshDatabase;

    public function test_track_validation_error_visible_and_input_preserved(): void
    {
        $this->from(route('booking.track'))
            ->followingRedirects()
            ->post(route('booking.track.lookup'), ['reference' => '', 'whatsapp' => '081234567890'])
            ->assertOk()
            ->assertSee('Nomor booking wajib diisi.')
            ->assertSee('data-form-errors', false)
            ->assertSee('value="081234567890"', false);

        $this->from(route('booking.track'))
            ->followingRedirects()
            ->post(route('booking.track.lookup'), [
                'reference' => 'SP-00000000-999-ZZZZ',
                'whatsapp' => '080000000000',
            ])
            ->assertOk()
            ->assertSee('Data booking tidak ditemukan')
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('value="SP-00000000-999-ZZZZ"', false)
            ->assertSee('value="080000000000"', false);
    }

    public function test_public_hold_limit_per_whatsapp(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $cars = Car::query()->where('is_active', true)->take(4)->get();
        $service = app(BookingService::class);

        foreach ($cars->take(3) as $index => $car) {
            $service->create($this->bookingData($car, [
                'pickup_date' => today()->addDays($index * 2)->toDateString(),
                'return_date' => today()->addDays($index * 2 + 1)->toDateString(),
            ]));
        }

        try {
            $service->create($this->bookingData($cars[3], [
                'customer_whatsapp' => '+62 812-3456-7890',
                'pickup_date' => today()->addDays(10)->toDateString(),
                'return_date' => today()->addDays(11)->toDateString(),
            ]));
            $this->fail('Booking keempat seharusnya ditolak batas hold.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('sudah memiliki 3 booking', $exception->errors()['customer_whatsapp'][0]);
        }

        // Nomor lain tidak ikut tertahan.
        $other = $service->create($this->bookingData($cars[3], [
            'customer_whatsapp' => '081298765432',
            'pickup_date' => today()->addDays(10)->toDateString(),
            'return_date' => today()->addDays(11)->toDateString(),
        ]));
        $this->assertNotNull($other['booking']->id);
    }

    public function test_login_limiter_per_account_and_auth_audit_trail(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'email' => 'admin-uji@example.com',
            'password' => Hash::make('kata-sandi-benar'),
        ]);

        // Lima gagal dari IP berbeda-beda: limiter per akun yang menahan.
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->call('POST', route('admin.login'), [
                'email' => 'admin-uji@example.com',
                'password' => 'salah',
            ], [], [], ['REMOTE_ADDR' => '203.0.113.'.$attempt])
                ->assertSessionHasErrors('email');
        }

        $this->call('POST', route('admin.login'), [
            'email' => 'admin-uji@example.com',
            'password' => 'kata-sandi-benar',
        ], [], [], ['REMOTE_ADDR' => '203.0.113.99'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(5, ActivityLog::query()->where('event', 'auth.login_failed')->count());
        $this->assertSame(1, ActivityLog::query()->where('event', 'auth.login_blocked')->count());
        $this->assertStringNotContainsString(
            'admin-uji@example.com',
            json_encode(ActivityLog::query()->where('event', 'auth.login_failed')->first()->properties),
        );

        RateLimiter::clear('admin-login:'.hash('sha256', 'admin-uji@example.com'));
        $this->post(route('admin.login'), [
            'email' => 'admin-uji@example.com',
            'password' => 'kata-sandi-benar',
        ])->assertRedirect(route('admin.dashboard'));
        $this->assertSame(1, ActivityLog::query()->where('event', 'auth.login')->count());

        $this->actingAs($admin)->post(route('admin.logout'))->assertRedirect(route('home'));
        $this->assertSame(1, ActivityLog::query()->where('event', 'auth.logout')->count());
    }

    public function test_sensitive_reads_are_audit_logged_without_pii(): void
    {
        Storage::fake('private');
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = Customer::query()->create([
            'name' => 'Pelanggan Rahasia',
            'whatsapp' => '081234567890',
            'emergency_contact_name' => 'Keluarga',
            'emergency_contact_relation' => 'Ayah',
            'emergency_contact_phone' => '081398765432',
        ]);
        $this->assertSame('6281234567890', $customer->fresh()->whatsapp);
        Storage::disk('private')->put('documents/ktp.jpg', 'isi-dokumen');
        $document = CustomerDocument::query()->create([
            'customer_id' => $customer->id,
            'document_type' => 'KTP',
            'path' => 'documents/ktp.jpg',
            'original_name' => 'ktp-rahasia.jpg',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.customers.documents.show', [$customer, $document]))
            ->assertOk();
        $log = ActivityLog::query()->where('event', 'customer.document_viewed')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertStringNotContainsString('ktp-rahasia', json_encode($log->properties));
        $this->assertStringNotContainsString('Pelanggan Rahasia', json_encode($log->properties));

        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create($this->bookingData($car))['booking'];
        Storage::disk('private')->put('proofs/bukti.jpg', 'isi-bukti');
        $payment = Payment::query()->create([
            'booking_id' => $booking->id,
            'amount' => 400000,
            'status' => 'pending',
            'proof_path' => 'proofs/bukti.jpg',
        ]);

        $this->actingAs($admin)->get(route('admin.payments.proof', $payment))->assertOk();
        $this->assertSame(1, ActivityLog::query()->where('event', 'payment.proof_viewed')->count());

        $this->actingAs($admin)->get(route('admin.reports.export'))->assertOk();
        $exportLog = ActivityLog::query()->where('event', 'report.exported')->firstOrFail();
        $this->assertSame($admin->id, $exportLog->user_id);
        $this->assertStringNotContainsString('Pelanggan Uji', json_encode($exportLog->properties));
    }

    public function test_unit_count_guard_counts_maintenance(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $car->update(['unit_count' => 2]);
        CarMaintenancePeriod::query()->create([
            'car_id' => $car->id,
            'start_date' => today()->addDay()->toDateString(),
            'end_date' => today()->addDays(3)->toDateString(),
            'unit_count' => 2,
        ]);

        $this->assertSame(2, $car->fresh()->peakActiveBookingUnits());

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->from(route('admin.cars.edit', $car))
            ->put(route('admin.cars.update', $car), [
                'name' => $car->name,
                'slug' => $car->slug,
                'unit_count' => 1,
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('unit_count');
        $this->assertSame(2, $car->fresh()->unit_count);
    }

    public function test_customer_whatsapp_normalized_and_duplicate_rejected_across_formats(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $payload = [
            'name' => 'Pelanggan Satu',
            'whatsapp' => '0812-3456-7890',
            'emergency_contact_name' => 'Keluarga',
            'emergency_contact_relation' => 'Ayah',
            'emergency_contact_phone' => '081398765432',
        ];

        $this->actingAs($admin)->post(route('admin.customers.store'), $payload)
            ->assertRedirect();
        $this->assertSame('6281234567890', Customer::query()->firstOrFail()->whatsapp);

        $this->actingAs($admin)
            ->from(route('admin.customers.create'))
            ->post(route('admin.customers.store'), array_merge($payload, [
                'name' => 'Pelanggan Dua',
                'whatsapp' => '+6281234567890',
            ]))
            ->assertSessionHasErrors('whatsapp');
        $this->assertSame(1, Customer::query()->count());
    }

    public function test_admin_user_seeder_does_not_touch_fleet_data(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $car->pricing->update(['daily_price' => 123456]);
        config([
            'admin.name' => 'Admin Baru',
            'admin.email' => 'admin-baru@example.com',
            'admin.password' => 'kata-sandi-baru',
        ]);

        $this->seed(AdminUserSeeder::class);

        $this->assertDatabaseHas('users', ['email' => 'admin-baru@example.com', 'role' => 'admin']);
        $this->assertSame(123456, $car->pricing->fresh()->daily_price);
    }

    public function test_zero_pricing_shows_as_unavailable_not_rp0(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        Pricing::query()->where('car_id', $car->id)->update([
            'daily_price' => 0,
            'weekly_price' => -1,
            'monthly_price' => 7000000,
        ]);

        $pricing = $car->pricing->fresh();
        $this->assertNull($pricing->daily_price);
        $this->assertNull($pricing->weekly_price);
        $this->assertSame(7000000, $pricing->monthly_price);
    }

    private function bookingData(Car $car, array $overrides = []): array
    {
        return array_merge([
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->toDateString(),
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
