<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Jobs\SendAdminPushNotification;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Car;
use App\Models\Customer;
use App\Models\Pricing;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\BookingNotificationService;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AuditRoundTenTest extends TestCase
{
    use RefreshDatabase;

    public function test_derived_customer_can_be_hidden_until_new_booking(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->seed(CarSeeder::class);
        $car = Car::query()->firstOrFail();
        $booking = $this->makeBooking($car, '081234567890');

        $this->actingAs($admin)->get(route('admin.customers.index'))
            ->assertOk()->assertSee('Pelanggan Uji')->assertSee('Hapus dari daftar')
            ->assertSee('Unduh CSV Pelanggan');

        $this->actingAs($admin)->post(route('admin.customers.derived.dismiss'), [
            'booking_id' => $booking->id,
        ])->assertRedirect();
        $this->assertDatabaseHas('bookings', ['id' => $booking->id]);
        $this->actingAs($admin)->get(route('admin.customers.index'))
            ->assertOk()->assertDontSee('Pelanggan dari Booking (belum tersimpan)');

        $this->makeBooking($car, '+62 812-3456-7890', 'SP-UJI-2');
        $this->actingAs($admin)->get(route('admin.customers.index'))
            ->assertOk()->assertSee('Pelanggan dari Booking (belum tersimpan)');
    }

    public function test_admin_downloads_and_dashboard_buttons(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->seed(CarSeeder::class);
        $car = Car::query()->firstOrFail();
        $this->makeBooking($car, '081234567890');
        Customer::query()->create([
            'name' => '=Pelanggan CSV', 'whatsapp' => '081298765432',
            'emergency_contact_name' => 'Keluarga', 'emergency_contact_relation' => 'Ayah',
            'emergency_contact_phone' => '081300000000',
        ]);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()->assertSee('Unduh CSV Booking')->assertSee('Unduh CSV Pelanggan')
            ->assertSee('Unduh CSV Laporan')->assertSee('Pasang Aplikasi Admin');
        $bookings = $this->actingAs($admin)->get(route('admin.bookings.export'))->assertOk();
        $this->assertStringContainsString('Kode Booking', $bookings->streamedContent());
        $this->assertStringContainsString('no-store', (string) $bookings->headers->get('Cache-Control'));
        $customers = $this->actingAs($admin)->get(route('admin.customers.export'))->assertOk();
        $this->assertStringContainsString("'=Pelanggan CSV", $customers->streamedContent());
        $this->assertDatabaseHas('activity_logs', ['event' => 'booking.exported']);
        $this->assertDatabaseHas('activity_logs', ['event' => 'customer.exported']);
    }

    public function test_login_password_eye_and_pwa_assets(): void
    {
        $this->get(route('admin.login'))->assertOk()
            ->assertSee('data-password-toggle="password"', false)
            ->assertSee('Lihat kata sandi');
        $manifest = json_decode(file_get_contents(public_path('admin/manifest.webmanifest')), true);
        $this->assertSame('/admin', $manifest['start_url']);
        $this->assertSame('/admin', $manifest['scope']);
        $this->assertNotEmpty($manifest['icons']);
        $worker = file_get_contents(public_path('admin-service-worker.js'));
        $this->assertStringContainsString('tidak pernah cache', $worker);
        $this->assertStringNotContainsString("cache.put(request", strstr($worker, "request.mode === 'navigate'") ?: '');
    }

    public function test_alphard_hiace_pricing_invariant_including_driver(): void
    {
        $this->seed(CarSeeder::class);
        foreach (['alphard-g', 'hiace'] as $slug) {
            $pricing = Car::query()->where('slug', $slug)->firstOrFail()->pricing;
            $pricing->update(array_fill_keys(Pricing::PRICE_FIELDS, 123456));
            $fresh = $pricing->fresh();
            if ($slug === 'alphard-g') {
                $this->assertNull($fresh->daily_price);
                $this->assertNull($fresh->weekly_price);
                $this->assertSame(45000000, $fresh->monthly_price);
            } else {
                $this->assertNull($fresh->monthly_price);
            }
            $this->assertNull($fresh->driver_daily_price);
            $this->assertNull($fresh->driver_weekly_price);
            $this->assertNull($fresh->driver_monthly_price);
        }
    }

    public function test_push_is_after_response_capped_and_pruned(): void
    {
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->seed(CarSeeder::class);
        $booking = $this->makeBooking(Car::query()->firstOrFail(), '081234567890');
        app(BookingNotificationService::class)->notifyAdmins($booking);
        Queue::assertPushed(SendAdminPushNotification::class);

        for ($i = 1; $i <= 12; $i++) {
            $admin->pushSubscriptions()->create([
                'endpoint_hash' => hash('sha256', 'endpoint-'.$i),
                'endpoint' => 'https://fcm.googleapis.com/fcm/send/'.$i,
                'public_key' => 'key', 'auth_token' => 'auth', 'device_name' => 'Perangkat '.$i,
            ]);
        }
        $this->actingAs($admin)->postJson(route('admin.notifications.push-subscriptions.store'), [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/baru',
            'keys' => ['p256dh' => 'BAbcdefghijklmnopqrstuvwxyz_0123456789-abcdefghijk', 'auth' => 'abcdefghijk0123456789-_'],
        ])->assertCreated();
        $this->assertSame(10, $admin->pushSubscriptions()->count());

        PushSubscription::query()->update(['last_used_at' => now()->subDays(181)]);
        Artisan::call('activity-logs:prune');
        $this->assertSame(0, PushSubscription::query()->count());
    }

    public function test_activity_log_retention_prunes_old_auth_logs(): void
    {
        ActivityLog::query()->forceCreate([
            'event' => 'auth.login_failed', 'description' => 'lama',
            'created_at' => now()->subDays(181), 'updated_at' => now()->subDays(181),
        ]);
        ActivityLog::query()->forceCreate([
            'event' => 'customer.updated', 'description' => 'baru',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Artisan::call('activity-logs:prune');
        $this->assertDatabaseMissing('activity_logs', ['event' => 'auth.login_failed']);
        $this->assertDatabaseHas('activity_logs', ['event' => 'customer.updated']);
    }

    private function makeBooking(Car $car, string $whatsapp, string $reference = 'SP-UJI-1'): Booking
    {
        return Booking::query()->create([
            'reference' => $reference,
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->addDay(),
            'return_date' => today()->addDays(2),
            'pickup_location' => 'Depok',
            'return_location' => 'Depok',
            'customer_name' => 'Pelanggan Uji',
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
}
