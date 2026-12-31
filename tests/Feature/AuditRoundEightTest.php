<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Car;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Pricing;
use App\Models\User;
use App\Services\BookingService;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuditRoundEightTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_input_survives_car_deactivation_only_for_same_car_form(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $inactive = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $inactive->update(['is_active' => false]);
        $other = Car::query()->where('slug', 'yaris-at')->firstOrFail();
        $third = Car::query()->where('slug', 'brio-at')->firstOrFail();
        $data = $this->bookingData($inactive, [
            'pickup_date' => today()->addDays(2)->toDateString(),
            'return_date' => today()->addDays(3)->toDateString(),
            'pickup_location' => 'Lokasi Draft Ambil',
            'return_location' => 'Lokasi Draft Kembali',
            'customer_name' => 'Nama Draft Uji',
            'customer_notes' => 'Catatan draft uji',
        ]);

        $this->post(route('bookings.store'), $data)
            ->assertRedirectToRoute('vehicles.index')
            ->assertSessionHas('booking_error');
        $this->assertDatabaseCount('bookings', 0);

        // Draft berisi data pribadi: hanya form mobil terkait yang diisi,
        // form mobil lain tidak boleh ikut terisi.
        $this->get(route('vehicles.index'))->assertOk();
        $this->get(route('bookings.create', $other))
            ->assertOk()
            ->assertDontSee('Nama Draft Uji');
        $inactive->update(['is_active' => true]);
        $this->get(route('bookings.create', $inactive))
            ->assertOk()
            ->assertSee('value="Nama Draft Uji"', false)
            ->assertSee('value="Lokasi Draft Ambil"', false)
            ->assertSee('value="Lokasi Draft Kembali"', false)
            ->assertSee('value="'.today()->addDays(2)->toDateString().'"', false)
            ->assertSee('Catatan draft uji');

        // Booking berhasil tercatat: draft dibersihkan.
        $this->post(route('bookings.store'), $data)
            ->assertRedirect();
        $this->assertDatabaseCount('bookings', 1);
        $this->get(route('bookings.create', $third))
            ->assertOk()
            ->assertDontSee('Nama Draft Uji');
    }

    public function test_customer_document_and_on_site_payment_actions_are_audited_without_raw_pii(): void
    {
        Storage::fake('private');
        $admin = User::factory()->create(['role' => 'admin']);
        $payload = [
            'name' => 'Nama Rahasia Pelanggan',
            'whatsapp' => '081234567890',
            'email' => 'rahasia@example.test',
            'address' => 'Alamat Rahasia No. 1',
            'admin_notes' => 'Catatan admin rahasia',
            'instagram' => '@akun.rahasia',
            'tiktok' => '@akun_rahasia',
            'emergency_contact_name' => 'Keluarga Rahasia',
            'emergency_contact_relation' => 'Ibu',
            'emergency_contact_phone' => '081398765432',
            'documents' => [
                'KTP' => UploadedFile::fake()->image('ktp-nama-rahasia.jpg'),
            ],
        ];

        $this->actingAs($admin)->post(route('admin.customers.store'), $payload)
            ->assertSessionHasNoErrors();
        $customer = Customer::query()->firstOrFail();

        $this->actingAs($admin)->put(route('admin.customers.update', $customer), array_merge($payload, [
            'name' => 'Nama Baru Rahasia',
            'whatsapp' => '081234567891',
            'documents' => [],
        ]))->assertSessionHasNoErrors();

        foreach (['sim-pertama.jpg', 'sim-pengganti.jpg'] as $fileName) {
            $this->actingAs($admin)->post(route('admin.customers.documents.store', $customer), [
                'document_type' => 'SIM',
                'document' => UploadedFile::fake()->image($fileName),
            ])->assertSessionHasNoErrors();
        }
        $sim = $customer->documents()->where('document_type', 'SIM')->firstOrFail();
        $this->actingAs($admin)
            ->delete(route('admin.customers.documents.destroy', [$customer, $sim]))
            ->assertSessionHasNoErrors();

        $this->actingAs($admin)->delete(route('admin.customers.destroy', $customer))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('customers', ['id' => $customer->id]);

        foreach ([
            'customer.created',
            'customer.updated',
            'customer.document_uploaded',
            'customer.document_replaced',
            'customer.document_deleted',
            'customer.deleted',
        ] as $event) {
            $this->assertDatabaseHas('activity_logs', [
                'event' => $event,
                'subject_id' => $customer->id,
                'user_id' => $admin->id,
            ]);
        }
        $updated = ActivityLog::query()->where('event', 'customer.updated')->firstOrFail();
        $this->assertContains('name', $updated->properties['changed_fields']);
        $this->assertContains('whatsapp', $updated->properties['changed_fields']);

        $encodedLogs = ActivityLog::query()->get()
            ->map(fn (ActivityLog $log): string => $log->description.' '.json_encode($log->properties))
            ->implode("\n");
        foreach ([
            'Nama Rahasia Pelanggan', 'Nama Baru Rahasia', '081234567890',
            '6281234567891', 'rahasia@example.test', 'Alamat Rahasia',
            'Catatan admin rahasia', 'akun.rahasia', 'akun_rahasia',
            'Keluarga Rahasia', '081398765432', 'ktp-nama-rahasia.jpg',
            'sim-pertama.jpg', 'sim-pengganti.jpg',
        ] as $secret) {
            $this->assertStringNotContainsString($secret, $encodedLogs);
        }

        // Pembayaran Diterima di Tempat juga tercatat.
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create($this->bookingData($car))['booking'];
        $booking->update(['status' => BookingStatus::Confirmed]);
        $this->actingAs($admin)
            ->put(route('admin.bookings.payment-received', $booking))
            ->assertSessionHasNoErrors();
        $paymentLog = ActivityLog::query()
            ->where('event', 'payment.received_on_site')
            ->firstOrFail();
        $this->assertSame($booking->reference, $paymentLog->properties['booking_reference']);
        $this->assertSame(400000, $paymentLog->properties['after']['amount']);
        $this->assertStringNotContainsString(
            '081234567890',
            $paymentLog->description.' '.json_encode($paymentLog->properties),
        );
    }

    public function test_admin_pages_and_csv_export_are_no_store_and_security_headers_are_global(): void
    {
        $home = $this->get(route('home'))->assertOk();
        $this->assertSame('nosniff', $home->headers->get('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $home->headers->get('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $home->headers->get('Referrer-Policy'));
        $this->assertStringContainsString(
            "frame-ancestors 'self'",
            (string) $home->headers->get('Content-Security-Policy'),
        );

        $login = $this->get(route('admin.login'))->assertOk();
        $this->assertStringContainsString('no-store', (string) $login->headers->get('Cache-Control'));

        $admin = User::factory()->create(['role' => 'admin']);
        $dashboard = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->assertStringContainsString('no-store', (string) $dashboard->headers->get('Cache-Control'));

        $export = $this->actingAs($admin)->get(route('admin.reports.export'))
            ->assertDownload('laporan-pembayaran.csv');
        $this->assertStringContainsString('no-store', (string) $export->headers->get('Cache-Control'));
    }

    public function test_alphard_migration_enforces_monthly_only_pricing_on_existing_data(): void
    {
        $this->seed(CarSeeder::class);
        $alphard = Car::query()->where('slug', 'alphard-g')->firstOrFail();
        $other = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        Pricing::query()->where('car_id', $alphard->id)->update([
            'daily_price' => 2500000,
            'weekly_price' => 15000000,
            'monthly_price' => 40000000,
        ]);

        $migration = require database_path('migrations/2026_12_31_160000_enforce_alphard_monthly_only_pricing.php');
        $migration->up();

        $pricing = Pricing::query()->where('car_id', $alphard->id)->firstOrFail();
        $this->assertNull($pricing->daily_price);
        $this->assertNull($pricing->weekly_price);
        $this->assertSame(45000000, $pricing->monthly_price);
        $this->assertSame(
            400000,
            Pricing::query()->where('car_id', $other->id)->firstOrFail()->daily_price,
        );

        // Baris harga hilang pun dibuat ulang dengan nilai yang benar.
        $pricing->delete();
        $migration->up();
        $recreated = Pricing::query()->where('car_id', $alphard->id)->firstOrFail();
        $this->assertNull($recreated->daily_price);
        $this->assertNull($recreated->weekly_price);
        $this->assertSame(45000000, $recreated->monthly_price);
    }

    public function test_array_input_is_rejected_without_server_error(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $data = $this->bookingData($car, [
            'customer_name' => ['Nama'],
            'customer_whatsapp' => ['081234567890'],
            'customer_instagram' => ['akun'],
            'emergency_contact_phone' => ['081398765432'],
        ]);

        $this->from(route('bookings.create', $car))
            ->post(route('bookings.store'), $data)
            ->assertRedirectBackWithErrors(['customer_name', 'customer_whatsapp', 'customer_instagram']);
        $this->followingRedirects()
            ->from(route('bookings.create', $car))
            ->post(route('bookings.store'), $data)
            ->assertOk();
        $this->assertDatabaseCount('bookings', 0);

        $this->followingRedirects()
            ->get(route('vehicles.index', ['search' => ['avanza']]))
            ->assertOk();
        $this->get(route('bookings.created', 'SP-TIDAK-ADA').'?token[]=x')
            ->assertRedirectToRoute('booking.track');

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.customers.index', ['q' => ['nama']]))
            ->assertOk();
        $this->actingAs($admin)->followingRedirects()
            ->from(route('admin.customers.create'))
            ->post(route('admin.customers.store'), [
                'name' => ['Nama'],
                'whatsapp' => ['081234567890'],
                'instagram' => ['akun'],
                'emergency_contact_name' => 'Keluarga',
                'emergency_contact_relation' => 'Ibu',
                'emergency_contact_phone' => ['081398765432'],
            ])
            ->assertOk();
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_non_profile_social_links_are_rejected_and_dotted_whatsapp_is_consistent(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();

        $this->post(route('bookings.store'), $this->bookingData($car, [
            'customer_instagram' => 'https://www.instagram.com/p/ABC123xyz/',
            'customer_tiktok' => 'https://www.tiktok.com/@penyewa.uji/video/123456',
        ]))->assertSessionHasErrors(['customer_instagram', 'customer_tiktok']);

        $this->post(route('bookings.store'), $this->bookingData($car, [
            'customer_instagram' => 'https://www.tiktok.com/@penyewa.uji',
            'customer_tiktok' => 'https://www.instagram.com/penyewa.uji/',
        ]))->assertSessionHasErrors(['customer_instagram', 'customer_tiktok']);
        $this->assertDatabaseCount('bookings', 0);

        $this->post(route('bookings.store'), $this->bookingData($car, [
            'customer_whatsapp' => '0812.3456.7890',
            'emergency_contact_phone' => '0813.9876.5432',
            'customer_instagram' => 'https://www.instagram.com/penyewa.uji/',
            'customer_tiktok' => 'https://www.tiktok.com/@penyewa_uji',
        ]))->assertRedirect();
        $booking = Booking::query()->firstOrFail();
        $this->assertSame('6281234567890', $booking->customer_whatsapp);
        $this->assertSame('6281398765432', $booking->emergency_contact_phone);
        $this->assertSame('penyewa.uji', $booking->customer_instagram);
        $this->assertSame('penyewa_uji', $booking->customer_tiktok);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.drivers.store'), [
            'name' => 'Driver Titik',
            'whatsapp' => '0812.3456.7891',
            'availability_status' => 'available',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('drivers', [
            'name' => 'Driver Titik',
            'whatsapp' => '081234567891',
        ]);
        $this->assertSame(1, Driver::query()->count());
    }

    public function test_maintenance_range_is_bounded(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->from(route('admin.calendar.index'))
            ->post(route('admin.calendar.maintenance.store'), [
                'car_id' => $car->id,
                'start_date' => today()->toDateString(),
                'end_date' => today()->addDays(400)->toDateString(),
                'unit_count' => 1,
            ])
            ->assertSessionHasErrors('end_date');

        $this->actingAs($admin)->from(route('admin.calendar.index'))
            ->post(route('admin.calendar.maintenance.store'), [
                'car_id' => $car->id,
                'start_date' => today()->addYears(2)->toDateString(),
                'end_date' => today()->addYears(2)->addDay()->toDateString(),
                'unit_count' => 1,
            ])
            ->assertSessionHasErrors('start_date');
        $this->assertDatabaseCount('car_maintenance_periods', 0);

        $this->actingAs($admin)->post(route('admin.calendar.maintenance.store'), [
            'car_id' => $car->id,
            'start_date' => today()->addDay()->toDateString(),
            'end_date' => today()->addDays(30)->toDateString(),
            'unit_count' => 1,
            'note' => 'Perawatan wajar',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('car_maintenance_periods', 1);
    }

    public function test_deployment_guide_covers_dependencies_build_permissions_and_secure_cookie(): void
    {
        $guide = (string) file_get_contents(base_path('PANDUAN_DEPLOYMENT.md'));
        foreach ([
            'composer install --no-dev --optimize-autoloader',
            'npm ci',
            'npm run build',
            'public/build/',
            'storage/',
            'bootstrap/cache/',
            'chmod 775',
            'SESSION_SECURE_COOKIE=true',
        ] as $expected) {
            $this->assertStringContainsString($expected, $guide);
        }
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
