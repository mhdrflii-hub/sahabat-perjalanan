<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class BookingTrackingController extends Controller
{
    public function show(): View
    {
        return view('bookings.track', ['booking' => null]);
    }

    public function lookup(Request $request): View|RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'reference' => ['required', 'string', 'max:50'],
            'whatsapp' => ['required', 'string', 'max:30'],
        ], [
            'reference.required' => 'Nomor booking wajib diisi.',
            'reference.string' => 'Nomor booking tidak valid.',
            'reference.max' => 'Nomor booking terlalu panjang.',
            'whatsapp.required' => 'Nomor WhatsApp wajib diisi.',
            'whatsapp.string' => 'Nomor WhatsApp tidak valid.',
            'whatsapp.max' => 'Nomor WhatsApp terlalu panjang.',
        ]);

        if ($validator->fails()) {
            // Selalu kembali ke halaman Lacak (bukan halaman asal lain)
            // dengan error terlihat dan isian tidak hilang.
            return redirect()->route('booking.track')
                ->withErrors($validator)
                ->withInput($request->only('reference', 'whatsapp'));
        }

        $validated = $validator->validated();

        $reference = strtoupper(trim($validated['reference']));
        $whatsapp = $this->normalizePhone($validated['whatsapp']);
        // Limiter kegagalan per nomor WhatsApp ternormalisasi SAJA, bukan
        // kombinasi dengan nomor booking: mengganti-ganti nomor booking
        // (atau format penulisan WhatsApp) tidak boleh menghindarinya.
        $throttleKey = 'booking-track:'.hash('sha256', $whatsapp);

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return redirect()->route('booking.track')
                ->withInput($request->only('reference', 'whatsapp'))
                ->with('track_error', 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.');
        }

        $booking = Booking::query()->with(['car', 'payments'])
            ->where('reference', $reference)
            ->first();

        if (! $booking || $this->normalizePhone($booking->customer_whatsapp) !== $whatsapp) {
            RateLimiter::hit($throttleKey, 60);

            return redirect()->route('booking.track')
                ->withInput($request->only('reference', 'whatsapp'))
                ->with('track_error', 'Data booking tidak ditemukan, periksa nomor booking dan nomor WhatsApp');
        }

        RateLimiter::clear($throttleKey);

        return view('bookings.track', ['booking' => $booking]);
    }

    private function normalizePhone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        // Varian awalan internasional: 0062... dan +620... (kode negara
        // diikuti 0 trunk) harus jatuh ke nomor ternormalisasi yang sama.
        if (str_starts_with($digits, '0062')) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '620')) {
            $digits = '62'.substr($digits, 3);
        }

        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }
}
