<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookingRequest;
use App\Models\Booking;
use App\Models\Car;
use App\Services\BookingDraftService;
use App\Services\BookingService;
use App\Services\PricingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function create(Request $request, Car $car, PricingService $pricing, BookingDraftService $drafts): View|RedirectResponse
    {
        if (! $car->is_active) {
            // Form yang baru gagal validasi mendarat di sini dengan old
            // input; selamatkan ke draft session sebelum flash-nya habis,
            // supaya isian mobil ini tidak hilang.
            $drafts->remember($request->session(), $car->id, $request->session()->getOldInput());
            $message = $drafts->inputFor($request->session(), $car->id) !== null
                ? 'Kendaraan '.$car->name.' saat ini tidak tersedia untuk dipesan. Isian Anda kami simpan sementara khusus untuk kendaraan ini selama 30 menit — silakan pilih kendaraan lain atau kembali lagi nanti.'
                : 'Kendaraan '.$car->name.' saat ini tidak tersedia untuk dipesan. Silakan pilih kendaraan lain atau hubungi admin.';

            return redirect()->route('vehicles.index')
                ->with('booking_error', $message);
        }
        $car->load('pricing');

        $availableBookingServices = $pricing->availableServiceTypes($car->pricing);

        if ($availableBookingServices === []) {
            $drafts->remember($request->session(), $car->id, $request->session()->getOldInput());

            return redirect()->route('vehicles.show', $car);
        }

        // Draft hanya mengisi form mobil yang sama dan berumur pendek.
        // Old input dari error validasi terakhir tidak ditimpa.
        if ($request->session()->getOldInput() === []) {
            $draft = $drafts->inputFor($request->session(), $car->id);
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

    /**
     * Autosave draft saat pelanggan mengubah isian, khusus mobil ini.
     * Hanya field booking yang disimpan, maksimal 30 menit.
     */
    public function saveDraft(Request $request, Car $car, BookingDraftService $drafts): JsonResponse
    {
        $lock = Cache::lock('booking-session:'.$request->session()->getId(), 30);
        try {
            $lock->block(10);
        } catch (LockTimeoutException) {
            return response()->json(['saved' => false, 'stale' => true])
                ->header('Cache-Control', 'no-store, private');
        }
        try {
            // Session request ini bisa dimuat sebelum submit selesai.
            // Muat ulang di dalam lock agar token/idempotency hasil
            // submit terlihat dan tidak tertimpa salinan lama.
            $this->reloadPersistedSession($request);
            $key = $request->input('idempotency_key');
            $issuedKeys = $request->session()->get('booking_idempotency_keys', []);
            $alreadySubmitted = is_string($key) && $key !== ''
                && $request->session()->has('booking_idempotency_results.'.$key);
            if (! is_string($key) || ($issuedKeys[$car->id] ?? null) !== $key || $alreadySubmitted) {
                $request->session()->save();

                return response()->json(['saved' => false, 'stale' => true])
                    ->header('Cache-Control', 'no-store, private');
            }
            $drafts->remember($request->session(), $car->id, $request->all());
            $request->session()->save();

            return response()->json(['saved' => true])
                ->header('Cache-Control', 'no-store, private');
        } finally {
            $lock->release();
        }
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

    public function store(StoreBookingRequest $request, BookingService $bookings, BookingDraftService $drafts): RedirectResponse
    {
        // Serialkan mutasi session submit dengan autosave draft untuk
        // session yang sama. Autosave yang datang sesudahnya memuat
        // ulang session dan ditolak sebagai stale di saveDraft().
        $lock = Cache::lock('booking-session:'.$request->session()->getId(), 30);
        try {
            $lock->block(10);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([
                'customer_whatsapp' => 'Pengiriman sedang diproses, jadi booking belum terkirim. Isian Anda tetap di form ini — tunggu sebentar, lalu kirim lagi.',
            ]);
        }
        try {
            $this->reloadPersistedSession($request);

            $response = $this->storeLocked($request, $bookings, $drafts);
            // Simpan session selagi lock dipegang; middleware menyimpan
            // lagi sesudahnya dengan atribut yang sama.
            $request->session()->save();

            return $response;
        } finally {
            $lock->release();
        }
    }

    private function reloadPersistedSession(Request $request): void
    {
        $session = $request->session();
        if (! method_exists($session, 'loadSession') || ! method_exists($session, 'getHandler')) {
            return;
        }
        // Hanya muat ulang bila handler benar-benar punya salinan
        // tersimpan; session simulasi test tidak boleh terhapus.
        $persisted = $session->getHandler()->read($session->getId());
        if (is_string($persisted) && $persisted !== '') {
            $session->loadSession();
        }
    }

    private function storeLocked(StoreBookingRequest $request, BookingService $bookings, BookingDraftService $drafts): RedirectResponse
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
                $drafts->forget($request->session(), (int) $data['car_id']);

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
            // dengan penjelasan; isian disimpan khusus untuk mobil ini.
            $carStillActive = Car::query()->whereKey($data['car_id'])->where('is_active', true)->exists();
            if (! $carStillActive) {
                $drafts->remember($request->session(), (int) $data['car_id'], $request->all());

                return redirect()->route('vehicles.index')
                    ->with('booking_error', 'Kendaraan yang dipilih baru saja tidak tersedia untuk dipesan. Isian Anda kami simpan sementara khusus untuk kendaraan ini selama 30 menit — silakan pilih kendaraan lain atau kembali lagi nanti.');
            }
            $drafts->remember($request->session(), (int) $data['car_id'], $request->all());
            throw $exception;
        }
        $booking = $result['booking'];
        // Booking tercatat: draft isian tidak diperlukan lagi.
        $drafts->forget($request->session(), (int) $data['car_id']);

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

}
