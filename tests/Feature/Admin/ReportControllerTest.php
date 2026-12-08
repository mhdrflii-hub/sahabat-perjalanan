<?php

namespace Tests\Feature\Admin;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Car;
use App\Models\Payment;
use App\Models\User;
use App\Services\BookingService;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReportControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_monthly_and_yearly_filters_use_booking_creation_dates(): void
    {
        $this->travelTo('2026-10-01 09:00:00');
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $previousBooking = app(BookingService::class)->create([
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->toDateString(),
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => 'Pelanggan Oktober',
            'customer_whatsapp' => '081234567890',
        ])['booking'];
        $previousBooking->update(['status' => BookingStatus::Completed]);
        $this->travelTo('2026-11-14 09:00:00');
        app(BookingService::class)->create([
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->toDateString(),
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => 'Pelanggan November',
            'customer_whatsapp' => '081234567891',
        ])['booking'];
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $this->get(route('admin.reports.index', ['period' => 'daily']))
            ->assertOk()
            ->assertViewHas('bookingCount', 1);
        $this->get(route('admin.reports.index', ['period' => 'monthly']))
            ->assertOk()
            ->assertViewHas('bookingCount', 1);
        $this->get(route('admin.reports.index', ['period' => 'yearly']))
            ->assertOk()
            ->assertViewHas('bookingCount', 2);
    }

    #[DataProvider('spreadsheetValues')]
    public function test_export_prefixes_formula_values_after_whitespace_and_control_characters(
        string $value,
        string $expectedValue,
    ): void {
        $this->travelTo('2026-11-22 13:00:00');
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $car->update(['name' => $value]);
        $booking = $this->createReportBooking($car, $value, '081234567890');
        $admin = User::factory()->create(['role' => 'admin']);
        $payment = $this->createReportPayment($booking, $admin, PaymentStatus::Verified, now(), now()->toDateTimeString());

        $this->actingAs($admin)
            ->get(route('admin.reports.export', ['period' => 'daily']))
            ->assertDownload('laporan-pembayaran.csv')
            ->assertStreamedContent($this->expectedCsv([[
                $payment->verified_at->format('Y-m-d H:i:s'),
                $booking->reference,
                $expectedValue,
                $expectedValue,
                $payment->amount,
            ]]));
    }

    public static function spreadsheetValues(): array
    {
        return [
            'equals at start' => ['=1+1', "'=1+1"],
            'plus after spaces' => ['  +SUM(A1:A2)', "'  +SUM(A1:A2)"],
            'minus after tab' => ["\t-1+2", "'\t-1+2"],
            'at after line break' => ["\r\n@SUM(A1)", "'\r\n@SUM(A1)"],
            'equals after null byte' => ["\0=1+1", "'\0=1+1"],
            'plus after vertical tab' => ["\x0B+1", "'\x0B+1"],
            'at after unicode control' => ["\u{0085}@SUM(A1)", "'\u{0085}@SUM(A1)"],
            'minus after byte order mark' => ["\u{FEFF}-1+1", "'\u{FEFF}-1+1"],
            'at after unicode space' => ["\u{00A0}@SUM(A1)", "'\u{00A0}@SUM(A1)"],
            'ordinary text with whitespace' => [" \tSahabat Perjalanan", " \tSahabat Perjalanan"],
        ];
    }

    public function test_report_and_export_use_the_same_verified_payments_for_the_verification_date_period(): void
    {
        $this->travelTo('2026-11-22 13:00:00');
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $admin = User::factory()->create(['role' => 'admin']);
        $verifiedInPeriodBooking = $this->createReportBooking($car, 'Terverifikasi pada periode', '081234567890');
        $verifiedOutOfPeriodBooking = $this->createReportBooking($car, 'Terverifikasi di luar periode', '081234567891', 1);
        $pendingBooking = $this->createReportBooking($car, 'Belum terverifikasi', '081234567892', 2);
        $verifiedInPeriod = $this->createReportPayment(
            $verifiedInPeriodBooking,
            $admin,
            PaymentStatus::Verified,
            Carbon::parse('2026-11-22 12:00:00'),
            '2026-10-01 09:00:00',
        );
        $verifiedOutOfPeriod = $this->createReportPayment(
            $verifiedOutOfPeriodBooking,
            $admin,
            PaymentStatus::Verified,
            Carbon::parse('2026-10-21 12:00:00'),
            '2026-11-22 09:00:00',
        );
        $this->createReportPayment(
            $pendingBooking,
            $admin,
            PaymentStatus::Pending,
            null,
            '2026-11-22 10:00:00',
        );
        $period = ['from' => '2026-11-22', 'to' => '2026-11-22'];

        $this->get(route('admin.reports.index'))
            ->assertRedirect(route('admin.login'));

        $report = $this->actingAs($admin)
            ->get(route('admin.reports.index', $period));

        $report->assertOk()
            ->assertViewHas('payments', fn ($payments): bool => $payments->total() === 1
                && $payments->first()?->id === $verifiedInPeriod->id)
            ->assertViewHas('verifiedPaymentCount', 1)
            ->assertSee('Waktu verifikasi');

        $this->get(route('admin.reports.export', $period))
            ->assertDownload('laporan-pembayaran.csv')
            ->assertStreamedContent($this->expectedCsv([[
                $verifiedInPeriod->verified_at->format('Y-m-d H:i:s'),
                $verifiedInPeriodBooking->reference,
                $verifiedInPeriodBooking->customer_name,
                $car->name,
                $verifiedInPeriod->amount,
            ]]));
    }

    private function createReportBooking(Car $car, string $customerName, string $customerWhatsapp, int $pickupDayOffset = 0): Booking
    {
        $pickupDate = today()->addDays($pickupDayOffset)->toDateString();
        $booking = app(BookingService::class)->create([
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => $pickupDate,
            'return_date' => $pickupDate,
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => $customerName,
            'customer_whatsapp' => $customerWhatsapp,
        ])['booking'];
        $booking->status = BookingStatus::Completed;
        $booking->save();

        return $booking;
    }

    private function createReportPayment(
        Booking $booking,
        User $admin,
        PaymentStatus $status,
        ?Carbon $verifiedAt,
        string $createdAt,
    ): Payment {
        $payment = Payment::query()->create([
            'booking_id' => $booking->id,
            'amount' => $booking->total_price,
            'proof_path' => 'payment-proofs/report.png',
            'status' => $status,
            'verified_by' => $status === PaymentStatus::Verified ? $admin->id : null,
            'verified_at' => $verifiedAt,
        ]);
        $payment->created_at = Carbon::parse($createdAt);
        $payment->save();

        return $payment->refresh();
    }

    /**
     * @param  list<list<string|int>>  $rows
     */
    private function expectedCsv(array $rows): string
    {
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, ['Tanggal Verifikasi', 'Kode Booking', 'Pelanggan', 'Kendaraan', 'Nominal']);

        foreach ($rows as $row) {
            fputcsv($stream, $row);
        }

        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return $content;
    }
}
