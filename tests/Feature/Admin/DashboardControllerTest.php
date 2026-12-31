<?php

namespace Tests\Feature\Admin;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\ActivityLog;
use App\Models\Car;
use App\Models\Payment;
use App\Models\User;
use App\Services\BookingService;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_metrics_charts_and_activity_reflect_database_records(): void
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
            'customer_name' => 'Pelanggan Dashboard',
            'customer_whatsapp' => '081234567890',
        ])['booking'];
        $booking->update(['status' => BookingStatus::Ongoing]);
        $admin = User::factory()->create(['role' => 'admin']);
        Payment::query()->create([
            'booking_id' => $booking->id,
            'amount' => 400000,
            'proof_path' => 'payment-proofs/verified.png',
            'status' => PaymentStatus::Verified,
            'verified_by' => $admin->id,
            'verified_at' => now(),
        ]);
        ActivityLog::query()->create([
            'user_id' => $admin->id,
            'event' => 'booking.status_updated',
            'description' => 'Status booking diperbarui.',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertSee('<meta name="robots" content="noindex,nofollow">', false)
            ->assertViewHas('vehicleTypeCount', 24)
            ->assertViewHas('activeVehicleTypeCount', 24)
            ->assertViewHas('ongoingBookingCount', 1)
            ->assertViewHas('activeBookingCount', 1)
            ->assertViewHas('verifiedRevenue', 400000)
            ->assertViewHas('revenueTotalInPeriod', 400000)
            ->assertViewHas('revenueHasData', true)
            ->assertViewHas('bookingCountInPeriod', 1)
            ->assertViewHas('bookingHasData', true)
            ->assertViewHas('revenueSeries', fn ($series): bool => $series->last()['value'] === 400000)
            ->assertViewHas('bookingSeries', fn ($series): bool => $series->last()['value'] === 1)
            ->assertSee('manifest.webmanifest')
            ->assertSee('Pasang Aplikasi')
            ->assertSee('Jenis kendaraan terdaftar')
            ->assertSee('Angka armada mewakili jenis kendaraan di katalog, bukan jumlah unit fisik.')
            ->assertSee('admin-dashboard-booking-table', false)
            ->assertSee('Pelanggan Dashboard')
            ->assertSee('Status booking diperbarui.');
    }

    public function test_dashboard_shows_empty_states_when_no_revenue_or_bookings_exist(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertViewHas('vehicleTypeCount', 24)
            ->assertViewHas('activeVehicleTypeCount', 24)
            ->assertViewHas('revenueHasData', false)
            ->assertViewHas('bookingCountInPeriod', 0)
            ->assertViewHas('bookingHasData', false)
            ->assertViewHas('revenueSeries', fn ($series): bool => $series->every(
                fn (array $point): bool => $point['value'] === 0 && $point['height'] === 0,
            ))
            ->assertViewHas('bookingSeries', fn ($series): bool => $series->every(
                fn (array $point): bool => $point['value'] === 0 && $point['height'] === 0,
            ))
            ->assertSee('Belum ada pendapatan terverifikasi dalam enam bulan terakhir.')
            ->assertSee('Belum ada booking dalam enam bulan terakhir.')
            ->assertDontSee('admin-chart-bar');
    }
}
