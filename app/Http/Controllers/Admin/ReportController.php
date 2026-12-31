<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'period' => ['nullable', 'in:daily,monthly,yearly,custom'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        [$from, $to] = $this->period($filters);
        $bookingQuery = Booking::query()
            ->with('car')
            ->when($from, fn ($query) => $query->whereDate('created_at', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('created_at', '<=', $to));
        $paymentRows = $this->payments($from, $to)
            ->with(['booking.car', 'verifier'])
            ->latest('id')
            ->paginate(10, ['*'], 'payments_page')
            ->withQueryString();

        return view('admin.reports.index', [
            'filters' => $filters + ['period' => $filters['period'] ?? 'monthly'],
            'from' => $from,
            'to' => $to,
            'verifiedRevenue' => $this->payments($from, $to)->sum('amount'),
            'verifiedPaymentCount' => $this->payments($from, $to)->count(),
            'bookingCount' => (clone $bookingQuery)->count(),
            'popularCars' => Booking::query()
                ->with('car')
                ->select('car_id')
                ->selectRaw('COUNT(*) as booking_count')
                ->whereIn('status', [
                    BookingStatus::Confirmed,
                    BookingStatus::Ongoing,
                    BookingStatus::Completed,
                ])
                ->when($from, fn ($query) => $query->whereDate('created_at', '>=', $from))
                ->when($to, fn ($query) => $query->whereDate('created_at', '<=', $to))
                ->groupBy('car_id')
                ->orderByDesc('booking_count')
                ->orderBy('car_id')
                ->limit(5)
                ->get(),
            'bookings' => $bookingQuery
                ->latest('id')
                ->paginate(10, ['*'], 'bookings_page')
                ->withQueryString(),
            'payments' => $paymentRows,
        ]);
    }

    public function export(Request $request, ActivityLogger $activity): StreamedResponse
    {
        $filters = $request->validate([
            'period' => ['nullable', 'in:daily,monthly,yearly,custom'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        [$from, $to] = $this->period($filters);
        $payments = $this->payments($from, $to)->with('booking.car')->latest('id');
        $activity->record('report.exported', 'Laporan pembayaran diekspor ke CSV.', null, [
            'period' => $filters['period'] ?? 'monthly',
            'from' => $from?->toDateString(),
            'to' => $to?->toDateString(),
            'row_count' => (clone $payments)->count(),
        ]);

        return response()->streamDownload(function () use ($payments): void {
            $stream = fopen('php://output', 'w');
            if ($stream === false) {
                throw new \RuntimeException('Tidak dapat membuka aliran ekspor laporan.');
            }

            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, $this->spreadsheetSafeValues([
                'Tanggal Verifikasi',
                'Kode Booking',
                'Pelanggan',
                'Kendaraan',
                'Nominal',
            ]));

            foreach ($payments->lazy(500) as $payment) {
                fputcsv($stream, $this->spreadsheetSafeValues([
                    $payment->verified_at?->format('Y-m-d H:i:s') ?? '',
                    $payment->booking->reference,
                    $payment->booking->customer_name,
                    $payment->booking->car->name,
                    (string) $payment->amount,
                ]));
            }

            fclose($stream);
        }, 'laporan-pembayaran.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            // Ekspor berisi nama pelanggan dan nominal: jangan di-cache.
            'Cache-Control' => 'no-store, private, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return Builder<Payment>
     */
    private function payments(?Carbon $from, ?Carbon $to): Builder
    {
        return Payment::query()
            ->where('status', PaymentStatus::Verified)
            ->whereHas('booking', fn ($q) => $q->where('status', '!=', BookingStatus::Cancelled))
            ->when($from, fn ($query) => $query->whereDate('verified_at', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('verified_at', '<=', $to));
    }

    /**
     * @param  array{period?: string, from?: string, to?: string}  $filters
     * @return array{?Carbon, ?Carbon}
     */
    private function period(array $filters): array
    {
        $period = $filters['period'] ?? ((isset($filters['from']) || isset($filters['to'])) ? 'custom' : 'monthly');

        if ($period === 'daily') {
            return [today()->startOfDay(), today()->endOfDay()];
        }

        if ($period === 'yearly') {
            return [today()->startOfYear(), today()->endOfYear()];
        }

        if ($period === 'monthly') {
            return [today()->startOfMonth(), today()->endOfMonth()];
        }

        return [
            isset($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : null,
            isset($filters['to']) ? Carbon::parse($filters['to'])->endOfDay() : null,
        ];
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function spreadsheetSafeValues(array $values): array
    {
        return array_map(fn (string $value): string => $this->spreadsheetSafe($value), $values);
    }

    private function spreadsheetSafe(string $value): string
    {
        // Spreadsheet apps may ignore leading whitespace and controls before formula operators.
        $startsWithFormula = preg_match('/^[\s\p{Z}\p{C}]*[=+\-@]/u', $value) === 1
            || preg_match('/^[\x00-\x20\x7F-\x9F]*[=+\-@]/', $value) === 1;

        return $startsWithFormula ? "'".$value : $value;
    }
}
