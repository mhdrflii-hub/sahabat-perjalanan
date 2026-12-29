<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BookingTrackingController extends Controller
{
    public function show(): View
    {
        return view('bookings.track', ['booking' => null]);
    }

    public function lookup(Request $request): View|RedirectResponse
    {
        $validated = $request->validate([
            'reference' => ['required', 'string', 'max:50'],
            'whatsapp' => ['required', 'string', 'max:30'],
        ]);

        $booking = Booking::query()->with('car')
            ->where('reference', strtoupper(trim($validated['reference'])))
            ->first();

        if (! $booking || $this->normalizePhone($booking->customer_whatsapp) !== $this->normalizePhone($validated['whatsapp'])) {
            return redirect()->route('booking.track')
                ->withInput($request->only('reference', 'whatsapp'))
                ->with('track_error', 'Data booking tidak ditemukan, periksa nomor booking dan nomor WhatsApp');
        }

        return view('bookings.track', ['booking' => $booking]);
    }

    private function normalizePhone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }
}
