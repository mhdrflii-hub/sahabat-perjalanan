<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Car;
use App\Models\Category;
use App\Models\Driver;
use App\Models\Payment;
use App\Models\User;
use App\Services\BookingService;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditRoundSevenTest extends TestCase
{
    use RefreshDatabase;

    public function test_effective_status_filter_pending_payment_and_car_activity(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create($this->bookingData($car))['booking'];
        // Hold lewat batas: efektif kedaluwarsa walau status mentah pending.
        $booking->update(['expires_at' => now()->subMinute()]);
        Payment::query()->create([
            'booking_id' => $booking->id,
            'amount' => 400000,
            'status' => PaymentStatus::Pending,
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.bookings.index', ['status' => BookingStatus::Expired->value]))
            ->assertOk()
            ->assertSee($booking->reference);
        $this->actingAs($admin)
            ->get(route('admin.bookings.index', ['status' => BookingStatus::PendingReview->value]))
            ->assertOk()
            ->assertDontSee($booking->reference);
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('pendingPaymentCount', 0)
            ->assertViewHas('pendingBookingCount', 0);
        $this->actingAs($admin)
            ->get(route('admin.cars.index'))
            ->assertOk()
            ->assertViewHas('cars', fn ($cars): bool => $cars->firstWhere('id', $car->id)->current_booking_count === 0);
    }

    public function test_push_allowlist_accepts_edge_and_apple_subdomains_only(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $keys = [
            'p256dh' => 'BAbcdefghijklmnopqrstuvwxyz_0123456789-abcdefghijk',
            'auth' => 'abcdefghijk0123456789-_',
        ];

        foreach ([
            'https://db5p.notify.windows.com/w/?token=abc',
            'https://wns2-wnp.notify.windows.com/w/?token=abc',
            'https://web.push.apple.com/abc',
            'https://api.push.apple.com/abc',
        ] as $endpoint) {
            $this->actingAs($admin)
                ->postJson(route('admin.notifications.push-subscriptions.store'), [
                    'endpoint' => $endpoint,
                    'keys' => $keys,
                ])
                ->assertCreated();
        }

        foreach ([
            'https://evilnotify.windows.com/w/?token=abc',
            'https://notify.windows.com.evil.example/w/?token=abc',
            'https://push.apple.com.evil.example/abc',
            'https://evilpush.apple.com/abc',
        ] as $endpoint) {
            $this->actingAs($admin)
                ->postJson(route('admin.notifications.push-subscriptions.store'), [
                    'endpoint' => $endpoint,
                    'keys' => $keys,
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('endpoint');
        }
    }

    public function test_changed_data_with_same_idempotency_key_is_not_silently_old_booking(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $car->update(['unit_count' => 2]);

        $form = $this->get(route('bookings.create', $car))->assertOk();
        $this->assertSame(1, preg_match('/name="idempotency_key" value="([^"]+)"/', $form->getContent(), $matches));
        $data = $this->bookingData($car, ['idempotency_key' => $matches[1]]);

        $this->post(route('bookings.store'), $data)->assertRedirect();
        $this->assertDatabaseCount('bookings', 1);

        // Back lalu isian diubah, kunci sama: harus ditolak jelas, bukan
        // diam-diam menampilkan booking lama.
        $changed = array_merge($data, ['customer_name' => 'Nama Berubah']);
        $this->from(route('bookings.create', $car))
            ->post(route('bookings.store'), $changed)
            ->assertSessionHasErrors('idempotency_key')
            ->assertSessionHasInput('customer_name', 'Nama Berubah');
        $this->assertDatabaseCount('bookings', 1);

        // Form berikutnya menerima kunci baru dan booking kedua bisa dibuat.
        $form = $this->get(route('bookings.create', $car))->assertOk();
        $this->assertSame(1, preg_match('/name="idempotency_key" value="([^"]+)"/', $form->getContent(), $matches2));
        $this->assertNotSame($matches[1], $matches2[1]);
        $this->post(route('bookings.store'), array_merge($changed, [
            'idempotency_key' => $matches2[1],
        ]))->assertRedirect();
        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_booking_validation_error_is_anchored_and_marked_per_field(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $data = $this->bookingData($car, ['customer_name' => '', 'customer_whatsapp' => 'bukan-nomor']);

        $this->from(route('bookings.create', $car))
            ->post(route('bookings.store'), $data)
            ->assertRedirect(route('bookings.create', $car).'#booking-form-errors')
            ->assertSessionHasErrors(['customer_name', 'customer_whatsapp']);

        $this->followingRedirects()
            ->from(route('bookings.create', $car))
            ->post(route('bookings.store'), $data)
            ->assertOk()
            ->assertSee('id="booking-form-errors"', false)
            ->assertSee('data-form-errors', false)
            ->assertSee('id="customer_name-error"', false)
            ->assertSee('aria-invalid="true"', false);
    }

    public function test_pasted_social_url_is_not_truncated_and_username_extracted(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();

        $this->post(route('bookings.store'), $this->bookingData($car, [
            'customer_instagram' => 'https://www.instagram.com/namaakun.panjang_123/?igsh=abc',
            'customer_tiktok' => 'https://www.tiktok.com/@namaakun.panjang_123?lang=id',
        ]))->assertRedirect();

        $booking = Booking::query()->firstOrFail();
        $this->assertSame('namaakun.panjang_123', $booking->customer_instagram);
        $this->assertSame('namaakun.panjang_123', $booking->customer_tiktok);
    }

    public function test_price_filter_accepts_indonesian_thousands_format(): void
    {
        $this->seed(CarSeeder::class);

        $this->get(route('vehicles.index', ['max_price' => '500.000']))
            ->assertOk()
            ->assertSee('Avanza Grand AT')
            ->assertDontSee('Reeborn AT');

        $this->get(route('vehicles.index', ['max_price' => 'bukan-angka']))
            ->assertRedirect(route('vehicles.index').'#filter-form-errors')
            ->assertSessionHasErrors('max_price');
    }

    public function test_driver_and_category_inline_old_input_stays_on_its_own_form(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $driver = Driver::query()->create([
            'name' => 'Driver Lama',
            'whatsapp' => '6281200000001',
            'availability_status' => 'available',
        ]);
        $otherDriver = Driver::query()->create([
            'name' => 'Driver Lain',
            'whatsapp' => '6281200000002',
            'availability_status' => 'available',
        ]);

        $this->actingAs($admin)
            ->followingRedirects()
            ->from(route('admin.drivers.index'))
            ->put(route('admin.drivers.update', $driver), [
                'form_context' => 'driver_edit_'.$driver->id,
                'name' => 'Nama Berubah',
                'whatsapp' => 'bukan-nomor',
                'availability_status' => 'unavailable',
            ])
            ->assertOk()
            ->assertSee('value="Nama Berubah"', false)
            ->assertSee('value="Driver Lain"', false);

        // Kategori bawaan sudah dibuat migration; pakai baris yang ada
        // supaya tidak tabrakan unique name/slug.
        $category = Category::query()->firstOrCreate(
            ['slug' => 'mpv-keluarga'],
            ['name' => 'MPV Keluarga'],
        );
        Category::query()->firstOrCreate(['slug' => 'suv'], ['name' => 'SUV']);

        $this->actingAs($admin)
            ->followingRedirects()
            ->from(route('admin.categories.index'))
            ->put(route('admin.categories.update', $category), [
                'form_context' => 'category_edit_'.$category->id,
                'name' => 'SUV',
            ])
            ->assertOk()
            ->assertSee('value="SUV"', false)
            ->assertDontSee('value="MPV Keluarga"', false);
        $this->assertSame('MPV Keluarga', $category->fresh()->name);
        $this->assertSame('Driver Lama', $driver->fresh()->name);
        $this->assertSame('Driver Lain', $otherDriver->fresh()->name);
    }

    public function test_admin_login_lands_on_dashboard_and_whatsapp_search_accepts_local_format(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create($this->bookingData($car))['booking'];
        $admin = User::factory()->create([
            'role' => 'admin',
            'email' => 'admin@example.com',
            'password' => 'password-rahasia',
        ]);

        $this->post(route('admin.login'), [
            'email' => 'admin@example.com',
            'password' => 'password-rahasia',
        ])->assertRedirect(route('admin.dashboard'));

        $this->actingAs($admin)
            ->get(route('admin.bookings.index', ['search' => '0812 3456']))
            ->assertOk()
            ->assertSee($booking->reference)
            ->assertSee('https://wa.me/6281234567890', false);
    }

    public function test_accept_button_hidden_when_car_inactive(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create($this->bookingData($car))['booking'];
        $car->update(['is_active' => false]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.bookings.show', $booking))
            ->assertOk()
            ->assertDontSee('Terima Order')
            ->assertSee('sedang nonaktif');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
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
