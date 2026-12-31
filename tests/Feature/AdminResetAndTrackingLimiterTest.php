<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\User;
use App\Services\BookingService;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminResetAndTrackingLimiterTest extends TestCase
{
    use RefreshDatabase;

    public function test_tracking_failures_are_limited_per_normalized_whatsapp_across_booking_references(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create($this->bookingData($car))['booking'];

        // Lima kegagalan dengan nomor booking berbeda-beda dan format
        // WhatsApp berbeda-beda, semuanya nomor yang sama ternormalisasi.
        $attempts = [
            ['SP-20261231-901-AAAA', '081234567890'],
            ['SP-20261231-902-BBBB', '+6281234567890'],
            ['SP-20261231-903-CCCC', '6281234567890'],
            ['SP-20261231-904-DDDD', '81234567890'],
            ['SP-20261231-905-EEEE', '+62 0812-3456-7890'],
        ];

        foreach ($attempts as [$reference, $whatsapp]) {
            $this->post(route('booking.track.lookup'), [
                'reference' => $reference,
                'whatsapp' => $whatsapp,
            ])->assertRedirectToRoute('booking.track')
                ->assertSessionHas('track_error', 'Data booking tidak ditemukan, periksa nomor booking dan nomor WhatsApp');
        }

        // Percobaan keenam tertahan limiter walaupun nomor booking dan
        // WhatsApp-nya kini benar.
        $this->post(route('booking.track.lookup'), [
            'reference' => $booking->reference,
            'whatsapp' => '081234567890',
        ])->assertRedirectToRoute('booking.track')
            ->assertSessionHas('track_error', 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.');
    }

    public function test_tracking_success_clears_failure_limiter_for_that_whatsapp(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = app(BookingService::class)->create($this->bookingData($car))['booking'];

        for ($i = 1; $i <= 4; $i++) {
            $this->post(route('booking.track.lookup'), [
                'reference' => 'SP-20261231-90'.$i.'-XXXX',
                'whatsapp' => '081234567890',
            ])->assertSessionHas('track_error', 'Data booking tidak ditemukan, periksa nomor booking dan nomor WhatsApp');
        }

        $this->post(route('booking.track.lookup'), [
            'reference' => $booking->reference,
            'whatsapp' => '+6281234567890',
        ])->assertOk()->assertSee($booking->reference);

        // Kegagalan sebelum sukses sudah dibersihkan: empat kegagalan
        // berikutnya belum menabrak limiter.
        for ($i = 5; $i <= 8; $i++) {
            $this->post(route('booking.track.lookup'), [
                'reference' => 'SP-20261231-90'.$i.'-YYYY',
                'whatsapp' => '081234567890',
            ])->assertSessionHas('track_error', 'Data booking tidak ditemukan, periksa nomor booking dan nomor WhatsApp');
        }
    }

    public function test_admin_password_reset_revokes_sessions_remember_token_and_push_subscriptions(): void
    {
        $admin = $this->makeAdminWithAccess('admin@example.com', 'kata-sandi-lama-123');
        $otherAdmin = $this->makeAdminWithAccess('admin-lain@example.com', 'kata-sandi-lain-123');
        $oldRememberToken = $admin->remember_token;

        config([
            'admin.name' => 'Administrator',
            'admin.email' => 'admin@example.com',
            'admin.password' => 'kata-sandi-baru-456',
        ]);
        $this->seed(AdminUserSeeder::class);

        $admin->refresh();
        $this->assertTrue(Hash::check('kata-sandi-baru-456', $admin->password));
        $this->assertNotSame($oldRememberToken, $admin->remember_token);
        $this->assertNotEmpty($admin->remember_token);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $admin->id)->count());
        $this->assertSame(0, $admin->pushSubscriptions()->count());

        // Akun admin lain tidak ikut dicabut.
        $this->assertSame(1, DB::table('sessions')->where('user_id', $otherAdmin->id)->count());
        $this->assertSame(1, $otherAdmin->pushSubscriptions()->count());
        $this->assertSame($otherAdmin->remember_token, $otherAdmin->fresh()->remember_token);
    }

    public function test_admin_seeder_rerun_with_same_password_does_not_revoke_access(): void
    {
        $admin = $this->makeAdminWithAccess('admin@example.com', 'kata-sandi-tetap-123');
        $rememberToken = $admin->remember_token;

        config([
            'admin.name' => 'Administrator',
            'admin.email' => 'admin@example.com',
            'admin.password' => 'kata-sandi-tetap-123',
        ]);
        $this->seed(AdminUserSeeder::class);

        $this->assertSame($rememberToken, $admin->fresh()->remember_token);
        $this->assertSame(1, DB::table('sessions')->where('user_id', $admin->id)->count());
        $this->assertSame(1, $admin->pushSubscriptions()->count());
    }

    private function makeAdminWithAccess(string $email, string $password): User
    {
        $admin = User::factory()->create([
            'email' => $email,
            'password' => Hash::make($password),
            'role' => 'admin',
        ]);
        $admin->forceFill(['remember_token' => 'remember-token-lama-'.$admin->id])->save();

        DB::table('sessions')->insert([
            'id' => 'session-lama-'.$admin->id,
            'user_id' => $admin->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Test',
            'payload' => 'payload',
            'last_activity' => now()->timestamp,
        ]);

        $admin->pushSubscriptions()->create([
            'endpoint_hash' => hash('sha256', 'https://fcm.googleapis.com/fcm/send/'.$admin->id),
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/'.$admin->id,
            'public_key' => 'p256dh',
            'auth_token' => 'auth',
            'content_encoding' => 'aes128gcm',
            'device_name' => 'Perangkat lama',
        ]);

        return $admin->fresh();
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
