<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Driver;
use App\Services\BookingStatusService;
use App\Services\DriverAssignmentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_column(BookingStatus::cases(), 'value'))],
            'search' => ['nullable', 'string', 'max:80'],
        ]);

        return view('admin.bookings.index', [
            'bookings' => Booking::query()
                ->with('car')
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->when($filters['search'] ?? null, function ($query, $search): void {
                    $query->where(function ($bookingQuery) use ($search): void {
                        $bookingQuery
                            ->where('reference', 'like', '%'.$search.'%')
                            ->orWhere('customer_name', 'like', '%'.$search.'%')
                            ->orWhere('customer_whatsapp', 'like', '%'.$search.'%');
                    });
                })
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
            'statuses' => BookingStatus::cases(),
        ]);
    }

    public function show(Booking $booking, BookingStatusService $statuses): View
    {
        return view('admin.bookings.show', [
            'booking' => $booking->load(['car', 'driver', 'payments.verifier']),
            'statuses' => $statuses->availableTransitions($booking),
            'drivers' => Driver::query()->where('availability_status', 'available')->orderBy('name')->get(),
        ]);
    }

    public function assignDriver(Request $request, Booking $booking, DriverAssignmentService $drivers): RedirectResponse
    {
        $data = $request->validate([
            'driver_id' => ['nullable', 'integer', 'exists:drivers,id'],
        ]);

        $drivers->assign($booking, isset($data['driver_id']) ? (int) $data['driver_id'] : null);

        return redirect()
            ->route('admin.bookings.show', $booking)
            ->with('status', 'Penugasan Driver berhasil diperbarui.');
    }

    public function updateStatus(
        Request $request,
        Booking $booking,
        BookingStatusService $statuses,
    ): RedirectResponse {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_column(BookingStatus::cases(), 'value'))],
            'admin_note' => ['nullable', 'string', 'max:1000', 'required_if:status,rejected'],
        ]);

        $statuses->transition(
            $booking,
            BookingStatus::from($data['status']),
            $data['admin_note'] ?? null,
        );

        return redirect()
            ->route('admin.bookings.show', $booking)
            ->with('status', 'Status booking berhasil diperbarui.');
    }
}
