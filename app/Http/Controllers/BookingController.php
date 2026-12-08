<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookingRequest;
use App\Models\Booking;
use App\Models\Car;
use App\Services\BookingService;
use App\Services\PricingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    public function create(Car $car, PricingService $pricing): View|RedirectResponse
    {
        abort_unless($car->is_active, 404);
        $car->load('pricing');

        $availableBookingServices = $pricing->availableServiceTypes($car->pricing);

        if ($availableBookingServices === []) {
            return redirect()->route('vehicles.show', $car);
        }

        return view('bookings.create', compact('car', 'availableBookingServices'));
    }

    public function store(StoreBookingRequest $request, BookingService $bookings): RedirectResponse
    {
        $result = $bookings->create($request->validated());
        $booking = $result['booking'];

        return redirect()
            ->route('bookings.created', $booking->reference)
            ->with('tracking_token', $result['tracking_token']);
    }

    public function created(string $reference): View
    {
        $booking = Booking::query()->with('car')->where('reference', $reference)->firstOrFail();
        $trackingToken = session('tracking_token');

        abort_unless(
            is_string($trackingToken) && $booking->hasValidTrackingToken($trackingToken),
            404,
        );

        return view('bookings.created', compact('booking', 'trackingToken'));
    }

    public function trackingForm(): View
    {
        return view('bookings.tracking-form');
    }

    public function track(Request $request): View
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:20'],
            'tracking_token' => ['required', 'string', 'size:64'],
        ], [
            'reference.required' => 'Kode booking wajib diisi.',
            'reference.string' => 'Kode booking harus berupa teks.',
            'reference.max' => 'Kode booking maksimal 20 karakter.',
            'tracking_token.required' => 'Token pelacakan privat wajib diisi.',
            'tracking_token.string' => 'Token pelacakan privat tidak valid.',
            'tracking_token.size' => 'Token pelacakan privat harus terdiri dari 64 karakter.',
        ]);

        $booking = Booking::query()
            ->with(['car', 'payments'])
            ->where('reference', $data['reference'])
            ->first();

        abort_unless($booking !== null && $booking->hasValidTrackingToken($data['tracking_token']), 404);

        return view('bookings.tracking', compact('booking'));
    }
}
