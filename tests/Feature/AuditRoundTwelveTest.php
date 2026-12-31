<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Car;
use App\Models\Pricing;
use App\Services\BookingService;
use App\Services\PricingService;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\CarSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class AuditRoundTwelveTest extends TestCase
{
    use RefreshDatabase;

    public function test_shorter_duration_is_capped_by_next_package_with_clear_breakdown(): void
    {
        $pricing = new Pricing([
            'daily_price' => 500000,
            'weekly_price' => 2500000,
            'monthly_price' => 7000000,
        ]);
        $service = app(PricingService::class);

        $sixDays = $service->calculate($pricing, 6, 'self_drive');
        $this->assertSame(2500000, $sixDays['total']);
        $this->assertSame(7, $sixDays['covered_days']);
        $this->assertTrue($sixDays['price_capped']);
        $this->assertStringContainsString('Harga dibatasi tarif paket berikutnya', $sixDays['cap_note']);
        $this->assertSame('weekly', $sixDays['items'][0]['unit']);
        $this->assertSame(2500000, $sixDays['items'][0]['subtotal']);

        $pricing->daily_price = 400000;
        $twentyNineDays = $service->calculate($pricing, 29, 'self_drive');
        $this->assertSame(7000000, $twentyNineDays['total']);
        $this->assertSame(30, $twentyNineDays['covered_days']);
        $this->assertSame('monthly', $twentyNineDays['items'][0]['unit']);

        // Total tidak naik-turun: durasi lebih pendek tidak lebih mahal.
        $previous = 0;
        for ($days = 1; $days <= 60; $days++) {
            $total = $service->calculate($pricing, $days, 'self_drive')['total'];
            $this->assertGreaterThanOrEqual($previous, $total, "Total {$days} hari turun dari durasi sebelumnya.");
            $previous = $total;
        }

        // Alphard hanya bulanan tetap khusus kelipatan 30 hari.
        $monthlyOnly = new Pricing(['monthly_price' => 45000000]);
        $this->assertSame(45000000, $service->calculate($monthlyOnly, 30, 'self_drive')['total']);
        foreach ([29, 31] as $days) {
            try {
                $service->calculate($monthlyOnly, $days, 'self_drive');
                $this->fail("Durasi {$days} hari tarif bulanan saja seharusnya ditolak.");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_alphard_hiace_name_variants_stay_locked(): void
    {
        $hiace = Car::query()->create([
            'name' => 'Hiace Premio', 'slug' => 'hiace-premio',
            'make' => 'Toyota', 'model' => 'Hiace Premio',
            'is_active' => true, 'unit_count' => 1,
        ]);
        $this->assertSame('Hiace Premio', $hiace->fresh()->name);
        $this->assertSame('hiace-premio', $hiace->fresh()->slug);
        $hiace->pricing()->firstOrFail()->update(array_fill_keys(Pricing::PRICE_FIELDS, 123456));
        foreach (Pricing::PRICE_FIELDS as $field) {
            $this->assertNull($hiace->pricing()->firstOrFail()->{$field});
        }

        $alphard = Car::query()->create([
            'name' => 'Alphard G AT', 'slug' => 'alphard-g-at',
            'make' => 'Toyota', 'model' => 'Alphard G AT',
            'is_active' => true, 'unit_count' => 1,
        ]);
        $this->assertSame('Alphard G AT', $alphard->fresh()->name);
        $alphard->pricing()->firstOrFail()->update(array_fill_keys(Pricing::PRICE_FIELDS, 123456));
        $fresh = $alphard->pricing()->firstOrFail();
        $this->assertNull($fresh->daily_price);
        $this->assertNull($fresh->weekly_price);
        $this->assertSame(45000000, $fresh->monthly_price);
        $this->assertNull($fresh->driver_daily_price);
        $this->assertNull($fresh->driver_weekly_price);
        $this->assertNull($fresh->driver_monthly_price);

        // Varian yang hanya terlihat dari model juga terkunci.
        $commuter = Car::query()->create([
            'name' => 'Commuter Premium', 'slug' => 'commuter-premium',
            'make' => 'Toyota', 'model' => 'Hiace Commuter',
            'is_active' => true, 'unit_count' => 1,
        ]);
        $this->assertTrue($commuter->isHiace());
        foreach (Pricing::PRICE_FIELDS as $field) {
            $this->assertNull($commuter->pricing()->firstOrFail()->{$field});
        }
    }

    public function test_booking_whatsapp_lock_timeout_is_friendly_429_not_500(): void
    {
        $this->seed(CarSeeder::class);
        config(['booking.lock_wait_seconds' => 0]);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $lock = Cache::lock(
            'booking-hold:'.hash('sha256', '6281234567890'),
            30,
        );
        $this->assertTrue($lock->acquire());
        try {
            app(BookingService::class)->create($this->bookingData($car));
            $this->fail('Lock booking yang penuh seharusnya menjawab 429.');
        } catch (ThrottleRequestsException $exception) {
            $this->assertSame(429, $exception->getStatusCode());
            $this->assertStringContainsString('booking belum terkirim', $exception->getMessage());
        } finally {
            $lock->release();
        }
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_global_public_hold_limit_mitigates_fake_number_spam(): void
    {
        $this->seed(CarSeeder::class);
        config(['booking.max_active_public_holds' => 2]);
        $cars = Car::query()->where('is_active', true)->take(3)->get();
        $service = app(BookingService::class);

        foreach ($cars->take(2) as $index => $car) {
            $service->create($this->bookingData($car, [
                'customer_whatsapp' => '08120000000'.($index + 1),
                'pickup_date' => today()->addDays(1 + $index * 2)->toDateString(),
                'return_date' => today()->addDays(2 + $index * 2)->toDateString(),
            ]));
        }

        try {
            $service->create($this->bookingData($cars[2], [
                'customer_whatsapp' => '081200000099',
                'pickup_date' => today()->addDays(10)->toDateString(),
                'return_date' => today()->addDays(11)->toDateString(),
            ]));
            $this->fail('Booking publik ketiga seharusnya ditolak batas global.');
        } catch (ValidationException $exception) {
            $message = $exception->errors()['customer_whatsapp'][0];
            $this->assertStringContainsString('Antrean booking online', $message);
            $this->assertStringContainsString('hubungi admin', $message);
        }
        $this->assertSame(2, Booking::query()->where('status', BookingStatus::PendingReview->value)->count());
    }

    public function test_unique_whatsapp_command_cleans_empty_and_non_digit_values(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropUnique('customers_whatsapp_unique');
        });
        $base = [
            'email' => null, 'address' => null, 'admin_notes' => null,
            'instagram' => null, 'tiktok' => null,
            'emergency_contact_name' => 'Keluarga', 'emergency_contact_relation' => 'Ayah',
            'emergency_contact_phone' => '6281300000000',
            'created_at' => now(), 'updated_at' => now(),
        ];
        DB::table('customers')->insert([
            [...$base, 'name' => 'Kosong Satu', 'whatsapp' => ''],
            [...$base, 'name' => 'Kosong Dua', 'whatsapp' => '   '],
            [...$base, 'name' => 'Huruf', 'whatsapp' => 'bukan-nomor'],
            [...$base, 'name' => 'Tanda Baca', 'whatsapp' => '---'],
            [...$base, 'name' => 'Valid', 'whatsapp' => '081234567890'],
        ]);

        $this->assertSame(0, Artisan::call('customers:ensure-whatsapp-unique'));
        $this->assertSame(4, DB::table('customers')->whereNull('whatsapp')->count());
        $this->assertDatabaseHas('customers', ['name' => 'Valid', 'whatsapp' => '6281234567890']);
        // Idempoten dan index unik terpasang kembali.
        $this->assertSame(0, Artisan::call('customers:ensure-whatsapp-unique'));
        $indexes = collect(Schema::getIndexes('customers'))->pluck('name');
        $this->assertContains('customers_whatsapp_unique', $indexes);
    }

    public function test_admin_user_seeder_fails_hard_when_env_missing_or_invalid(): void
    {
        config(['admin.email' => null, 'admin.password' => null]);
        try {
            $this->seed(AdminUserSeeder::class);
            $this->fail('AdminUserSeeder env kosong seharusnya gagal keras.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ADMIN_EMAIL dan ADMIN_PASSWORD wajib diisi', $exception->getMessage());
        }

        config(['admin.email' => 'bukan-email', 'admin.password' => 'kata-sandi-panjang']);
        try {
            $this->seed(AdminUserSeeder::class);
            $this->fail('AdminUserSeeder email invalid seharusnya gagal keras.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('bukan alamat email yang valid', $exception->getMessage());
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_deploy_and_backup_docs_cover_safe_release_and_isolated_restore(): void
    {
        $deploy = file_get_contents(base_path('PANDUAN_DEPLOYMENT.md'));
        foreach ([
            'jangan pernah mengulang `key:generate`',
            'Situs yang sudah berjalan',
            'php artisan optimize:clear',
            'php artisan config:cache',
            'php artisan view:cache',
            'public/storage',
            'gagal keras',
            'BOOKING_MAX_ACTIVE_PUBLIC_HOLDS',
        ] as $expected) {
            // Variabel batas global didokumentasikan di .env.example.
            if ($expected === 'BOOKING_MAX_ACTIVE_PUBLIC_HOLDS') {
                $this->assertStringContainsString($expected, file_get_contents(base_path('.env.example')));
                continue;
            }
            $this->assertStringContainsString($expected, $deploy);
        }

        $backup = file_get_contents(base_path('PANDUAN_BACKUP_RESTORE.md'));
        foreach ([
            'dokumen privat pelanggan (KTP/SIM/KK)',
            'Jadwal backup rutin dan retensi',
            '14 backup harian',
            'Uji restore yang benar-benar terisolasi',
            'database uji baru',
            'folder aplikasi uji terpisah',
            'Matikan cron/scheduler, Web Push, email keluar',
            'Jangan memakai `--databases`',
        ] as $expected) {
            $this->assertStringContainsString($expected, $backup);
        }
    }

    public function test_fleet_filter_submit_button_does_not_stretch_on_error(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.fleet-filters { display: grid;', $css);
        $this->assertStringContainsString('align-items: start;', $css);
        $this->assertStringContainsString(
            '.fleet-filters > .fleet-filter-submit { align-self: start; height: 43px; min-height: 43px; white-space: nowrap; }',
            $css,
        );
        $this->seed(CarSeeder::class);
        $this->get(route('vehicles.index'))
            ->assertOk()
            ->assertSee('button button-dark fleet-filter-submit', false);
    }

    private function bookingData(Car $car, array $overrides = []): array
    {
        return array_merge([
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->addDay()->toDateString(),
            'return_date' => today()->addDays(2)->toDateString(),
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
