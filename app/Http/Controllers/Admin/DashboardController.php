<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Car;
use App\Models\Payment;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(): View
    {
        $months = collect(range(5, 0))
            ->map(fn (int $offset): Carbon => now()->startOfMonth()->subMonths($offset));
        $firstMonth = $months->first()->copy()->startOfMonth();
        $lastMonth = $months->last()->copy()->endOfMonth();
        $monthKeys = $months->map(fn (Carbon $month): string => $month->format('Y-m'));
        $monthExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', verified_at)"
            : "DATE_FORMAT(verified_at, '%Y-%m')";
        $revenueByMonth = Payment::query()
            ->where('status', PaymentStatus::Verified)
            ->whereHas('booking', fn ($q) => $q->where('status', '!=', BookingStatus::Cancelled))
            ->whereBetween('verified_at', [$firstMonth, $lastMonth])
            ->selectRaw("$monthExpression as month_key, SUM(amount) as total")
            ->groupByRaw($monthExpression)
            ->pluck('total', 'month_key');
        $bookingMonthExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', created_at)"
            : "DATE_FORMAT(created_at, '%Y-%m')";
        $bookingsByMonth = Booking::query()
            ->whereBetween('created_at', [$firstMonth, $lastMonth])
            ->selectRaw("$bookingMonthExpression as month_key, COUNT(*) as total")
            ->groupByRaw($bookingMonthExpression)
            ->pluck('total', 'month_key');
        $revenueMaximum = max(1, (int) $revenueByMonth->max());
        $bookingMaximum = max(1, (int) $bookingsByMonth->max());

        return view('admin.dashboard.index', [
            'vehicleTypeCount' => Car::query()->count(),
            'activeVehicleTypeCount' => Car::query()->where('is_active', true)->count(),
            'ongoingBookingCount' => Booking::query()
                ->where('status', BookingStatus::Ongoing)
                ->whereDate('pickup_date', '<=', today())
                ->whereDate('return_date', '>=', today())
                ->count(),
            'bookingCount' => Booking::query()->count(),
            'activeBookingCount' => Booking::query()
                ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Ongoing])
                ->count(),
            'pendingBookingCount' => Booking::query()
                ->whereEffectiveStatusIn([BookingStatus::PendingReview])
                ->count(),
            // Pembayaran pending pada booking yang efektifnya sudah
            // kedaluwarsa/ditolak/dibatalkan tidak lagi menunggu verifikasi.
            'pendingPaymentCount' => Payment::query()
                ->where('status', PaymentStatus::Pending)
                ->whereHas('booking', fn ($q) => $q->whereEffectiveStatusNotIn([
                    BookingStatus::Expired,
                    BookingStatus::Rejected,
                    BookingStatus::Cancelled,
                ]))
                ->count(),
            'verifiedRevenue' => Payment::query()->where('status', PaymentStatus::Verified)->whereHas('booking', fn ($q) => $q->where('status', '!=', BookingStatus::Cancelled))->sum('amount'),
            'revenueTotalInPeriod' => (int) $revenueByMonth->sum(),
            'revenueHasData' => $revenueByMonth->sum() > 0,
            'bookingCountInPeriod' => (int) $bookingsByMonth->sum(),
            'bookingHasData' => $bookingsByMonth->sum() > 0,
            'revenueSeries' => $months->map(function (Carbon $month) use ($revenueByMonth, $revenueMaximum): array {
                $value = (int) $revenueByMonth->get($month->format('Y-m'), 0);

                return [
                    'label' => $month->format('m/Y'),
                    'value' => $value,
                    'height' => $value > 0 ? (int) max(4, round(($value / $revenueMaximum) * 100)) : 0,
                ];
            }),
            'bookingSeries' => $months->map(function (Carbon $month) use ($bookingsByMonth, $bookingMaximum): array {
                $value = (int) $bookingsByMonth->get($month->format('Y-m'), 0);

                return [
                    'label' => $month->format('m/Y'),
                    'value' => $value,
                    'height' => $value > 0 ? (int) max(4, round(($value / $bookingMaximum) * 100)) : 0,
                ];
            }),
            'recentBookings' => Booking::query()
                ->with('car')
                ->latest('id')
                ->limit(8)
                ->get(),
            'recentActivities' => ActivityLog::query()
                ->with('user')
                ->latest('id')
                ->limit(6)
                ->get(),
        ]);
    }
}
