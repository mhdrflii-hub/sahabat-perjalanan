<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookingRequest;
use App\Models\Booking;
use App\Models\Car;
use App\Services\BookingService;
use App\Services\PricingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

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

    public function estimate(Request $request, PricingService $pricing): JsonResponse
    {
        $data = $request->validate([
            'car_id' => ['required', 'integer', 'exists:cars,id'],
            'service_type' => ['required', 'in:self_drive,with_driver'],
            'pickup_date' => ['required', 'date', 'after_or_equal:today'],
            'return_date' => ['required', 'date', 'after_or_equal:pickup_date'],
        ], [
            'car_id.required' => 'Kendaraan wajib dipilih.',
            'car_id.integer' => 'Pilihan kendaraan tidak valid.',
            'car_id.exists' => 'Kendaraan yang dipilih tidak tersedia.',
            'service_type.required' => 'Jenis layanan wajib dipilih.',
            'service_type.in' => 'Jenis layanan yang dipilih tidak valid.',
            'pickup_date.required' => 'Tanggal pengambilan wajib diisi.',
            'pickup_date.date' => 'Tanggal pengambilan tidak valid.',
            'pickup_date.after_or_equal' => 'Tanggal pengambilan tidak boleh sebelum hari ini.',
            'return_date.required' => 'Tanggal pengembalian wajib diisi.',
            'return_date.date' => 'Tanggal pengembalian tidak valid.',
            'return_date.after_or_equal' => 'Tanggal pengembalian tidak boleh sebelum tanggal pengambilan.',
        ]);

        $car = Car::query()
            ->where('is_active', true)
            ->with('pricing')
            ->find((int) $data['car_id']);

        if ($car === null) {
            throw ValidationException::withMessages([
                'car_id' => 'Kendaraan yang dipilih tidak tersedia.',
            ]);
        }

        if ($car->pricing === null) {
            throw ValidationException::withMessages([
                'service_type' => 'Tarif kendaraan belum tersedia. Silakan hubungi Admin.',
            ]);
        }

        $pickupDate = Carbon::parse($data['pickup_date'])->startOfDay();
        $returnDate = Carbon::parse($data['return_date'])->startOfDay();
        $days = max(1, (int) $pickupDate->diffInDays($returnDate));

        if ($days > 365) {
            throw ValidationException::withMessages([
                'return_date' => 'Durasi sewa tidak boleh melebihi 365 hari.',
            ]);
        }

        try {
            $calculation = $pricing->calculate($car->pricing, $days, $data['service_type']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $monthlyOnly = ($car->pricing->daily_price ?? 0) <= 0
                && ($car->pricing->weekly_price ?? 0) <= 0
                && ($car->pricing->monthly_price ?? 0) > 0;
            throw ValidationException::withMessages([
                'return_date' => $monthlyOnly
                    ? 'Booking online kendaraan ini khusus paket bulanan (minimal 30 hari). Untuk durasi lain, hubungi admin.'
                    : 'Tarif untuk layanan atau durasi ini belum tersedia. Silakan hubungi admin.',
            ]);
        }

        return response()->json([
            'car_name' => $car->name,
            'service_type' => $data['service_type'],
            'pickup_date' => $pickupDate->toDateString(),
            'return_date' => $returnDate->toDateString(),
            ...$calculation,
        ]);
    }

    public function store(StoreBookingRequest $request, BookingService $bookings): RedirectResponse
    {
        $result = $bookings->create($request->validated());
        $booking = $result['booking'];

        $request->session()->put('booking_tracking_tokens.'.$booking->reference, $result['tracking_token']);

        return redirect()
            ->route('bookings.created', $booking->reference)
            ->with('booking_confirmation_reference', $booking->reference);
    }

    public function created(Request $request, string $reference): View|RedirectResponse
    {
        $booking = Booking::query()->with('car')->where('reference', $reference)->first();

        $token = (string) ($request->query('token')
            ?? $request->session()->get('booking_tracking_tokens.'.$reference, ''));

        if ($booking === null || $token === '' || ! $booking->hasValidTrackingToken($token)) {
            return redirect()->route('booking.track')
                ->with('track_error', 'Untuk melihat detail booking, masukkan nomor booking dan nomor WhatsApp Anda.');
        }

        return view('bookings.created', compact('booking'));
    }
}
