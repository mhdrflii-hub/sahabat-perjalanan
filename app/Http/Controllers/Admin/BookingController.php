<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Payment;
use App\Services\ActivityLogger;
use App\Services\BookingStatusService;
use App\Services\DriverAssignmentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->whereEffectiveStatusIn([BookingStatus::from($status)]))
                ->when($filters['search'] ?? null, function ($query, $search): void {
                    $query->where(function ($bookingQuery) use ($search): void {
                        $bookingQuery
                            ->where('reference', 'like', '%'.$search.'%')
                            ->orWhere('customer_name', 'like', '%'.$search.'%');
                        foreach (Customer::whatsappSearchVariants($search) as $variant) {
                            $bookingQuery->orWhere('customer_whatsapp', 'like', '%'.$variant.'%');
                        }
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

    public function paymentReceived(Request $request, Booking $booking, ActivityLogger $activity): RedirectResponse
    {
        $recorded = DB::transaction(function () use ($request, $booking, $activity): bool {
            $lockedBooking = Booking::query()->lockForUpdate()->findOrFail($booking->id);

            if (! in_array($lockedBooking->status, [BookingStatus::Confirmed, BookingStatus::Ongoing], true)) {
                return false;
            }

            $alreadyVerified = Payment::query()
                ->where('booking_id', $lockedBooking->id)
                ->where('status', PaymentStatus::Verified->value)
                ->lockForUpdate()
                ->exists();

            if ($alreadyVerified) {
                return false;
            }

            $payment = Payment::create([
                'booking_id' => $lockedBooking->id,
                'amount' => $lockedBooking->total_price,
                'proof_path' => null,
                'status' => PaymentStatus::Verified,
                'admin_note' => 'Pembayaran diterima di tempat saat serah terima.',
                'verified_by' => $request->user()->id,
                'verified_at' => now(),
            ]);
            $activity->record(
                'payment.received_on_site',
                'Pembayaran diterima di tempat untuk booking '.$lockedBooking->reference.' dicatat.',
                $payment,
                [
                    'before' => [
                        'booking_status' => $lockedBooking->status->value,
                        'payment_status' => null,
                    ],
                    'after' => [
                        'booking_status' => $lockedBooking->status->value,
                        'payment_status' => $payment->status->value,
                        'amount' => $payment->amount,
                        'method' => 'on_site',
                    ],
                    'booking_reference' => $lockedBooking->reference,
                ],
            );

            return true;
        });

        if (! $recorded) {
            return back()->withErrors([
                'payment' => 'Pembayaran tidak dapat dicatat: booking harus berstatus Terkonfirmasi/Berlangsung dan belum memiliki pembayaran terverifikasi.',
            ]);
        }

        return back()->with('status', 'Pembayaran diterima di tempat berhasil dicatat.');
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
