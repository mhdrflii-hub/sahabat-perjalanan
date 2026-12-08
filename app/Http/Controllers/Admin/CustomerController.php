<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $latestBookingIds = Booking::query()
            ->selectRaw('MAX(id)')
            ->groupBy('customer_whatsapp');

        return view('admin.customers.index', [
            'filters' => $filters,
            'customers' => Booking::query()
                ->with('car')
                ->whereIn('id', $latestBookingIds)
                ->addSelect([
                    'customer_booking_count' => Booking::query()
                        ->from('bookings as customer_history')
                        ->selectRaw('COUNT(*)')
                        ->whereColumn('customer_history.customer_whatsapp', 'bookings.customer_whatsapp'),
                ])
                ->when($filters['search'] ?? null, function ($query, string $search): void {
                    $query->where(function ($customerQuery) use ($search): void {
                        $customerQuery
                            ->where('customer_name', 'like', '%'.$search.'%')
                            ->orWhere('customer_whatsapp', 'like', '%'.$search.'%')
                            ->orWhere('customer_email', 'like', '%'.$search.'%');
                    });
                })
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
        ]);
    }

    public function show(Booking $booking): View
    {
        return view('admin.customers.show', [
            'customer' => $booking,
            'bookings' => Booking::query()
                ->with(['car', 'driver', 'payments'])
                ->where('customer_whatsapp', $booking->customer_whatsapp)
                ->latest('id')
                ->paginate(20),
        ]);
    }
}
