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
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    /** Isian form yang diselamatkan saat mobil tujuan dinonaktifkan. */
    private const DRAFT_SESSION_KEY = 'booking_draft_input';

    private const DRAFT_TTL_MINUTES = 120;

    /** @var list<string> */
    private const DRAFT_FIELDS = [
        'service_type', 'pickup_date', 'return_date', 'pickup_location',
        'return_location', 'customer_name', 'customer_whatsapp',
        'customer_email', 'customer_instagram', 'customer_tiktok',
        'emergency_contact_name', 'emergency_contact_relation',
        'emergency_contact_phone', 'customer_notes', 'requirements_confirmed',
    ];

    public function create(Request $request, Car $car, PricingService $pricing): View|RedirectResponse
    {
        if (! $car->is_active) {
            // Form yang baru gagal validasi mendarat di sini dengan old
            // input; selamatkan ke draft session sebelum flash-nya habis,
            // supaya isian tetap terbawa ke form mobil lain.
            $this->rememberDraft($request, $request->session()->getOldInput());
            $message = $this->draftInput($request) !== null
                ? 'Kendaraan '.$car->name.' saat ini tidak tersedia untuk dipesan. Isian Anda kami simpan sementara — silakan pilih kendaraan lain, lalu periksa kembali data sebelum mengirim.'
                : 'Kendaraan '.$car->name.' saat ini tidak tersedia untuk dipesan. Silakan pilih kendaraan lain atau hubungi admin.';

            return redirect()->route('vehicles.index')
                ->with('booking_error', $message);
        }
        $car->load('pricing');

        $availableBookingServices = $pricing->availableServiceTypes($car->pricing);

        if ($availableBookingServices === []) {
            $this->rememberDraft($request, $request->session()->getOldInput());

            return redirect()->route('vehicles.show', $car);
        }

        // Isi form mobil lain dengan draft tersimpan (flash input biasa
        // hanya hidup satu request, jadi hilang begitu pelanggan membuka
        // daftar armada lalu memilih mobil lain). Old input dari error
        // validasi terakhir tidak ditimpa.
        if ($request->session()->getOldInput() === []) {
            $draft = $this->draftInput($request);
            if ($draft !== null) {
                $request->session()->flashInput($draft);
            }
        }

        // Kunci idempotensi per mobil di session: dua tab form yang sama
        // berbagi kunci, jadi submit kedua dikenali sebagai pengulangan.
        $issuedKeys = $request->session()->get('booking_idempotency_keys', []);
        $idempotencyKey = $issuedKeys[$car->id] ?? Str::random(40);
        $issuedKeys[$car->id] = $idempotencyKey;
        $request->session()->put('booking_idempotency_keys', $issuedKeys);

        return view('bookings.create', compact('car', 'availableBookingServices', 'idempotencyKey'));
    }

    public function estimate(Request $request, PricingService $pricing): JsonResponse
    {
        $data = $request->validate([
            'car_id' => ['required', 'integer', 'exists:cars,id'],
            'service_type' => ['required', 'in:self_drive,with_driver'],
            'pickup_date' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:'.now()->addYear()->toDateString()],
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
            'pickup_date.before_or_equal' => 'Tanggal pengambilan maksimal 1 tahun dari hari ini. Untuk jadwal lebih jauh, silakan hubungi admin.',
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
                    ? 'Booking online kendaraan ini khusus kelipatan 30 hari. Untuk durasi lain, hubungi admin.'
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
        $data = $request->validated();
        $idempotencyKey = $data['idempotency_key'] ?? null;

        if (is_string($idempotencyKey) && $idempotencyKey !== '') {
            $previous = $request->session()->get('booking_idempotency_results.'.$idempotencyKey);
            if (is_array($previous) && isset($previous['reference'])) {
                // Isian berubah setelah booking tercatat (mis. tombol Back
                // lalu data diganti): jangan diam-diam tampilkan booking
                // lama. Isian baru tetap terbawa kembali ke form, dan form
                // berikutnya menerima kunci baru.
                $previousFingerprint = $previous['fingerprint'] ?? null;
                if (is_string($previousFingerprint)) {
                    if (! hash_equals($previousFingerprint, BookingService::dataFingerprint($data))) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'Form ini sudah dipakai untuk booking '.$previous['reference'].' dengan data yang berbeda, jadi perubahan Anda belum terkirim. Periksa kembali isian di bawah ini, lalu kirim lagi sebagai booking baru bila memang ingin membuat booking lain.',
                        ]);
                    }
                } else {
                    // Sesi lama sebelum sidik jari disimpan: bandingkan
                    // langsung dengan booking tercatatnya.
                    $previousBooking = Booking::query()->where('reference', $previous['reference'])->first();
                    if ($previousBooking !== null) {
                        $bookings->ensureSameData($previousBooking, $data);
                    }
                }
                if (! empty($previous['tracking_token'])) {
                    $request->session()->put('booking_tracking_tokens.'.$previous['reference'], $previous['tracking_token']);
                }
                $request->session()->forget(self::DRAFT_SESSION_KEY);

                return redirect()
                    ->route('bookings.created', $previous['reference'])
                    ->with('booking_confirmation_reference', $previous['reference']);
            }

            $issuedKeys = $request->session()->get('booking_idempotency_keys', []);
            if (! in_array($idempotencyKey, $issuedKeys, true)) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'Form booking sudah kedaluwarsa. Muat ulang halaman booking lalu coba lagi.',
                ]);
            }
        }

        try {
            $result = $bookings->create($data);
        } catch (ValidationException $exception) {
            // Mobil dinonaktifkan di tengah pengisian: jangan lempar pelanggan
            // ke halaman 404 dan jangan hilangkan isiannya. Arahkan ke armada
            // dengan penjelasan; isian lama tetap terbawa ke form mobil lain.
            $carStillActive = Car::query()->whereKey($data['car_id'])->where('is_active', true)->exists();
            if (! $carStillActive) {
                $this->rememberDraft($request, $request->except(['_token', 'idempotency_key', 'car_id']));

                return redirect()->route('vehicles.index')
                    ->withInput($request->except(['_token', 'idempotency_key']))
                    ->with('booking_error', 'Kendaraan yang dipilih baru saja tidak tersedia untuk dipesan. Isian Anda kami simpan sementara — silakan pilih kendaraan lain, lalu periksa kembali data sebelum mengirim.');
            }
            throw $exception;
        }
        $booking = $result['booking'];
        // Booking tercatat: draft isian tidak diperlukan lagi.
        $request->session()->forget(self::DRAFT_SESSION_KEY);

        if (is_string($idempotencyKey) && $idempotencyKey !== '') {
            $request->session()->put('booking_idempotency_results.'.$idempotencyKey, [
                'reference' => $booking->reference,
                'tracking_token' => $result['tracking_token'],
                'fingerprint' => BookingService::dataFingerprint($data),
            ]);
            $issuedKeys = $request->session()->get('booking_idempotency_keys', []);
            unset($issuedKeys[$booking->car_id]);
            $request->session()->put('booking_idempotency_keys', $issuedKeys);
        }

        if ($result['tracking_token'] !== null) {
            $request->session()->put('booking_tracking_tokens.'.$booking->reference, $result['tracking_token']);
        } elseif ($result['duplicate'] && ! $request->session()->has('booking_tracking_tokens.'.$booking->reference)) {
            return redirect()->route('booking.track')
                ->with('track_error', 'Booking '.$booking->reference.' sudah tercatat. Masukkan nomor booking dan nomor WhatsApp untuk melihat statusnya.');
        }

        return redirect()
            ->route('bookings.created', $booking->reference)
            ->with('booking_confirmation_reference', $booking->reference);
    }

    public function created(Request $request, string $reference): View|RedirectResponse
    {
        $booking = Booking::query()->with(['car', 'payments'])->where('reference', $reference)->first();

        $queryToken = $request->query('token');
        $sessionToken = $request->session()->get('booking_tracking_tokens.'.$reference, '');
        $token = is_string($queryToken) ? $queryToken : (is_string($sessionToken) ? $sessionToken : '');

        if ($booking === null || $token === '' || ! $booking->hasValidTrackingToken($token)) {
            return redirect()->route('booking.track')
                ->with('track_error', 'Untuk melihat detail booking, masukkan nomor booking dan nomor WhatsApp Anda.');
        }

        return view('bookings.created', compact('booking'));
    }

    /**
     * Simpan isian form (hanya field booking bernilai skalar) di session
     * agar bisa mengisi form mobil lain. Draft kedaluwarsa sendiri dan
     * dihapus begitu booking berhasil tercatat.
     *
     * @param  array<string, mixed>  $input
     */
    private function rememberDraft(Request $request, array $input): void
    {
        $draft = [];
        foreach (self::DRAFT_FIELDS as $field) {
            $value = $input[$field] ?? null;
            if (is_scalar($value) && $value !== '') {
                $draft[$field] = $value;
            }
        }
        if ($draft === []) {
            return;
        }

        $request->session()->put(self::DRAFT_SESSION_KEY, [
            'input' => $draft,
            'saved_at' => now()->timestamp,
        ]);
    }

    /** @return array<string, mixed>|null */
    private function draftInput(Request $request): ?array
    {
        $stored = $request->session()->get(self::DRAFT_SESSION_KEY);
        if (! is_array($stored) || ! is_array($stored['input'] ?? null)) {
            return null;
        }
        $savedAt = $stored['saved_at'] ?? null;
        if (! is_int($savedAt) || $savedAt < now()->subMinutes(self::DRAFT_TTL_MINUTES)->timestamp) {
            $request->session()->forget(self::DRAFT_SESSION_KEY);

            return null;
        }

        $draft = array_filter(
            array_intersect_key($stored['input'], array_flip(self::DRAFT_FIELDS)),
            fn ($value): bool => is_scalar($value),
        );

        return $draft === [] ? null : $draft;
    }
}
