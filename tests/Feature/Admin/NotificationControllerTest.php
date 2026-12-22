<?php

namespace Tests\Feature\Admin;

use App\Models\Booking;
use App\Models\Car;
use App\Models\User;
use App\Services\BookingNotificationService;
use App\Services\BookingService;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_booking_creates_idempotent_notifications_for_admins_only(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $admins = User::factory()->count(2)->create(['role' => 'admin']);
        User::factory()->create(['role' => 'customer']);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = $this->createBooking($car);

        app(BookingNotificationService::class)->notifyAdmins($booking);

        $this->assertDatabaseCount('notifications', 2);
        foreach ($admins as $admin) {
            $this->assertDatabaseHas('notifications', [
                'type' => 'booking.created',
                'notifiable_type' => $admin->getMorphClass(),
                'notifiable_id' => $admin->getKey(),
                'dedupe_key' => 'booking-'.$booking->getKey().'-admin-'.$admin->getKey(),
            ]);
        }
    }

    public function test_admin_can_poll_and_read_only_their_own_notifications(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $otherAdmin = User::factory()->create(['role' => 'admin']);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $booking = $this->createBooking($car);
        $notification = $admin->notifications()->firstOrFail();

        $this->actingAs($admin)
            ->getJson(route('admin.notifications.poll'))
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.0.data.reference', $booking->reference);

        $this->actingAs($otherAdmin)
            ->getJson(route('admin.notifications.poll'))
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.0.data.reference', $booking->reference);

        $this->actingAs($otherAdmin)
            ->postJson(route('admin.notifications.read', $notification->id))
            ->assertNotFound();

        $this->actingAs($admin)
            ->postJson(route('admin.notifications.read', $notification->id))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_guest_cannot_access_admin_notification_feed(): void
    {
        $this->get(route('admin.notifications.index'))
            ->assertRedirect(route('admin.login'));

        $this->getJson(route('admin.notifications.poll'))
            ->assertUnauthorized();
    }

    private function createBooking(Car $car): Booking
    {
        return app(BookingService::class)->create([
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->toDateString(),
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => 'Pelanggan Notifikasi',
            'customer_whatsapp' => '081234567890',
        ])['booking'];
    }
}
