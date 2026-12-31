<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Jobs\SendAdminPushNotification;
use App\Models\Booking;
use App\Models\Car;
use App\Models\Customer;
use App\Models\Pricing;
use App\Models\User;
use App\Services\BookingNotificationService;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AuditRoundElevenTest extends TestCase
{
    use RefreshDatabase;

    public function test_push_uses_sync_and_deploy_docs_are_executable(): void
    {
        Queue::fake();
        $this->seed(CarSeeder::class);
        $booking = $this->makeBooking(Car::query()->firstOrFail(), '081234567890');
        app(BookingNotificationService::class)->notifyAdmins($booking);
        Queue::assertPushedOn('sync', SendAdminPushNotification::class);

        $this->assertStringContainsString('QUEUE_CONNECTION=sync', file_get_contents(base_path('.env.example')));
        $guide = file_get_contents(base_path('PANDUAN_DEPLOYMENT.md'));
        foreach ([
            'QUEUE_CONNECTION=sync',
            'queue:work --stop-when-empty',
            'down --retry=60 --secret=',
            'customers:ensure-whatsapp-unique',
            'selagi maintenance mode masih aktif',
        ] as $expected) {
            $this->assertStringContainsString($expected, $guide);
        }
    }

    public function test_unique_whatsapp_command_can_be_rerun_after_duplicates_cleaned(): void
    {
        $base = [
            'email' => null, 'address' => null, 'admin_notes' => null,
            'instagram' => null, 'tiktok' => null,
            'emergency_contact_name' => 'Keluarga', 'emergency_contact_relation' => 'Ayah',
            'emergency_contact_phone' => '6281300000000',
            'created_at' => now(), 'updated_at' => now(),
        ];
        DB::table('customers')->insert([
            [...$base, 'name' => 'Satu', 'whatsapp' => '081234567890'],
            [...$base, 'name' => 'Dua', 'whatsapp' => '+6281234567890'],
        ]);

        $this->assertSame(1, Artisan::call('customers:ensure-whatsapp-unique'));
        DB::table('customers')->where('name', 'Dua')->delete();
        $this->assertSame(0, Artisan::call('customers:ensure-whatsapp-unique'));
        $this->assertDatabaseHas('customers', ['name' => 'Satu', 'whatsapp' => '6281234567890']);
        // Idempoten: dijalankan lagi tetap berhasil.
        $this->assertSame(0, Artisan::call('customers:ensure-whatsapp-unique'));
    }

    public function test_csv_matches_page_filters_and_includes_derived_customers(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->seed(CarSeeder::class);
        $car = Car::query()->firstOrFail();
        $this->makeBooking($car, '6281234567890', 'SP-CSV-1', 'Pelanggan Turunan');
        $dismissed = $this->makeBooking($car, '6281299999999', 'SP-CSV-2', 'Pelanggan Sembunyi');
        Customer::query()->create([
            'name' => 'Pelanggan Tersimpan', 'whatsapp' => '081298765432',
            'emergency_contact_name' => 'Keluarga', 'emergency_contact_relation' => 'Ayah',
            'emergency_contact_phone' => '081300000000',
        ]);
        $this->actingAs($admin)->post(route('admin.customers.derived.dismiss'), [
            'booking_id' => $dismissed->id,
        ])->assertRedirect();

        // Pencarian format lokal 08... menemukan nomor tersimpan 628...
        $bookings = $this->actingAs($admin)
            ->get(route('admin.bookings.export', ['search' => '081234567890']))
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('SP-CSV-1', $bookings);
        $this->assertStringNotContainsString('SP-CSV-2', $bookings);

        $customers = $this->actingAs($admin)
            ->get(route('admin.customers.export', ['q' => '081234567890']))
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('Pelanggan Turunan', $customers);
        $this->assertStringContainsString('Pelanggan dari booking (belum tersimpan)', $customers);
        $this->assertStringNotContainsString('Pelanggan Tersimpan', $customers);

        $all = $this->actingAs($admin)->get(route('admin.customers.export'))
            ->assertOk()->streamedContent();
        $this->assertStringContainsString('Pelanggan Tersimpan', $all);
        $this->assertStringContainsString('Pelanggan Turunan', $all);
        $this->assertStringNotContainsString('Pelanggan Sembunyi', $all);
    }

    public function test_alphard_hiace_identity_case_insensitive_and_enforced_on_car_save(): void
    {
        $alphard = Car::query()->create([
            'name' => 'ALPHARD  G', 'slug' => 'ALPHARD-G', 'is_active' => true, 'unit_count' => 1,
        ]);
        $this->assertSame('Alphard G', $alphard->fresh()->name);
        $this->assertSame('alphard-g', $alphard->fresh()->slug);
        $this->assertSame(45000000, $alphard->pricing()->firstOrFail()->monthly_price);
        $this->assertNull($alphard->pricing()->firstOrFail()->driver_daily_price);

        $hiace = Car::query()->create([
            'name' => 'Toyota Hiace', 'slug' => 'HIACE', 'is_active' => true, 'unit_count' => 1,
        ]);
        $hiace->pricing()->firstOrFail()->update(array_fill_keys(Pricing::PRICE_FIELDS, 123456));
        $this->assertSame('hiace', $hiace->fresh()->slug);
        foreach (Pricing::PRICE_FIELDS as $field) {
            $this->assertNull($hiace->pricing()->firstOrFail()->{$field});
        }

        // Mobil biasa yang diganti namanya menjadi Alphard ikut ditegakkan.
        $alphard->delete();
        $other = Car::query()->create([
            'name' => 'Mobil Lain', 'slug' => 'mobil-lain', 'is_active' => true, 'unit_count' => 1,
        ]);
        $other->pricing()->create(array_fill_keys(Pricing::PRICE_FIELDS, 111111));
        $other->update(['name' => 'alphard g']);
        $this->assertSame('alphard-g', $other->fresh()->slug);
        $this->assertSame(45000000, $other->pricing()->firstOrFail()->monthly_price);
        $this->assertNull($other->pricing()->firstOrFail()->daily_price);
    }

    public function test_login_lock_timeout_is_friendly_429_not_500(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin@example.test']);
        $lock = Cache::lock('admin-login-lock:'.hash('sha256', $admin->email), 30);
        $this->assertTrue($lock->acquire());
        try {
            $this->post(route('admin.login'), [
                'email' => $admin->email, 'password' => 'password',
            ])->assertStatus(429)->assertSee('Terlalu banyak permintaan');
        } finally {
            $lock->release();
        }
    }

    public function test_derived_customers_deterministic_paginated_aggregate(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->seed(CarSeeder::class);
        $car = Car::query()->firstOrFail();
        for ($i = 1; $i <= 25; $i++) {
            $this->makeBooking(
                $car,
                '62812000000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'SP-TURUNAN-'.$i,
                'Turunan '.$i,
            );
        }
        // Booking kedua orang terakhir: tetap satu baris, jumlah 2,
        // dan barisnya memakai booking id terbesar.
        $latest = $this->makeBooking($car, '081200000025', 'SP-TURUNAN-26', 'Turunan 25 Terbaru');

        $pageOne = $this->actingAs($admin)->get(route('admin.customers.index'))->assertOk();
        $pageOne->assertSee('Turunan 25 Terbaru')->assertDontSee('Turunan 5<');
        $derived = $pageOne->viewData('derivedCustomers');
        $this->assertSame(25, $derived->total());
        $this->assertSame($latest->id, $derived->first()->id);
        $this->assertSame(2, (int) $derived->first()->bookings_count);

        $pageTwo = $this->actingAs($admin)
            ->get(route('admin.customers.index', ['derived_page' => 2]))->assertOk();
        $this->assertCount(5, $pageTwo->viewData('derivedCustomers')->items());
    }

    public function test_throttled_booking_submit_preserves_input(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $data = $this->bookingData($car, ['customer_name' => 'Nama Kena Throttle']);
        // Habiskan kuota throttle 5/menit dengan isian tidak valid.
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('bookings.store'), array_merge($data, ['customer_email' => 'bukan-email']));
        }
        $this->post(route('bookings.store'), $data)
            ->assertRedirectToRoute('bookings.create', $car)
            ->assertSessionHas('booking_error')
            ->assertSessionHasInput('customer_name', 'Nama Kena Throttle');
        $this->get(route('bookings.create', $car))
            ->assertOk()->assertSee('value="Nama Kena Throttle"', false);
        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_draft_autosave_only_related_car_short_lived_and_cleared_after_booking(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $other = Car::query()->where('slug', 'yaris-at')->firstOrFail();

        $this->postJson(route('bookings.draft', $car), [
            'customer_name' => 'Nama Draft Autosave',
            'customer_whatsapp' => '081234567890',
            '_token' => 'tidak-boleh-ikut',
        ])->assertOk();
        $this->get(route('bookings.create', $car))
            ->assertOk()->assertSee('value="Nama Draft Autosave"', false);
        $this->get(route('bookings.create', $other))
            ->assertOk()->assertDontSee('Nama Draft Autosave');

        // Umur draft pendek: lewat 30 menit tidak lagi mengisi form.
        $this->travel(31)->minutes();
        $this->get(route('bookings.create', $car))
            ->assertOk()->assertDontSee('Nama Draft Autosave');
        $this->travelBack();

        // Booking tercatat membersihkan draft mobil itu.
        $this->postJson(route('bookings.draft', $car), ['customer_name' => 'Nama Draft Autosave'])->assertOk();
        $this->post(route('bookings.store'), $this->bookingData($car))->assertRedirect();
        $this->get(route('bookings.create', $car))
            ->assertOk()->assertDontSee('Nama Draft Autosave');
    }

    private function makeBooking(Car $car, string $whatsapp, string $reference = 'SP-UJI-1', string $name = 'Pelanggan Uji'): Booking
    {
        return Booking::query()->create([
            'reference' => $reference,
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->addDay(),
            'return_date' => today()->addDays(2),
            'pickup_location' => 'Depok',
            'return_location' => 'Depok',
            'customer_name' => $name,
            'customer_whatsapp' => $whatsapp,
            'emergency_contact_name' => 'Keluarga Uji',
            'emergency_contact_relation' => 'Saudara kandung',
            'emergency_contact_phone' => '081398765432',
            'status' => BookingStatus::PendingReview,
            'total_price' => 400000,
            'pricing_snapshot' => [],
            'tracking_token_hash' => hash('sha256', 'token-'.$reference),
            'expires_at' => now()->addDay(),
        ]);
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
