<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Car;
use App\Models\Customer;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class BookingService
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly PricingService $pricing,
        private readonly BookingReferenceGenerator $references,
        private readonly BookingNotificationService $notifications,
    ) {}

    /**
     * @param array{
     *     car_id: int,
     *     service_type: string,
     *     pickup_date: string,
     *     return_date: string,
     *     pickup_location: string,
     *     return_location: string,
     *     customer_name: string,
     *     customer_whatsapp: string,
     *     customer_email?: ?string,
     *     customer_notes?: ?string,
     *     customer_instagram?: ?string,
     *     customer_tiktok?: ?string,
     *     emergency_contact_name?: ?string,
     *     emergency_contact_relation?: ?string,
     *     emergency_contact_phone?: ?string
     * } $data
     * @return array{booking: Booking, tracking_token: ?string, duplicate: bool}
     */
    public function create(array $data): array
    {
        $idempotencyKey = $data['idempotency_key'] ?? null;

        // Serialkan pembuatan booking secara global lalu per nomor
        // WhatsApp supaya batas hold global dan per nomor tidak bisa
        // dilewati request bersamaan. Urutan lock selalu sama.
        $waitSeconds = max(0, (int) config('booking.lock_wait_seconds', 5));
        $globalLock = Cache::lock('booking-hold-global', 30);
        $whatsappLock = Cache::lock(
            'booking-hold:'.hash('sha256', Customer::normalizeWhatsapp($data['customer_whatsapp'] ?? '')),
            30,
        );

        try {
            $result = $globalLock->block(
                $waitSeconds,
                fn (): array => $whatsappLock->block(
                    $waitSeconds,
                    fn (): array => $this->createInTransaction($data, $idempotencyKey),
                ),
            );
        } catch (LockTimeoutException) {
            // Antrean pembuatan booking sedang penuh: jawab 429 ramah,
            // bukan 500. Handler exception mengembalikan isian pelanggan
            // ke form booking yang sama.
            throw new ThrottleRequestsException(
                'Terlalu banyak pengiriman booking bersamaan, jadi booking belum terkirim. Isian Anda tetap tersimpan di form ini — tunggu sebentar, lalu kirim lagi.',
                null,
                ['Retry-After' => '30'],
            );
        } catch (QueryException $exception) {
            // Balapan dua request dengan kunci sama: yang kalah mengambil
            // booking yang sudah tercipta, bukan membuat duplikat/error.
            $existing = is_string($idempotencyKey) && $idempotencyKey !== ''
                ? Booking::query()->where('idempotency_key', $idempotencyKey)->first()
                : null;
            if ($existing === null) {
                throw $exception;
            }
            $this->ensureSameData($existing, $data);
            $result = ['booking' => $existing, 'tracking_token' => null, 'duplicate' => true];
        }

        if (! $result['duplicate']) {
            try {
                $this->notifications->notifyAdmins($result['booking']);
            } catch (Throwable $exception) {
                Log::error('Booking notification could not be persisted.', [
                    'booking_id' => $result['booking']->getKey(),
                    'exception_class' => $exception::class,
                ]);
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{booking: Booking, tracking_token: ?string, duplicate: bool}
     */
    private function createInTransaction(array $data, ?string $idempotencyKey): array
    {
        return DB::transaction(function () use ($data, $idempotencyKey): array {
            if (is_string($idempotencyKey) && $idempotencyKey !== '') {
                $existing = Booking::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
                if ($existing !== null) {
                    // Kunci sama tetapi isian berubah (mis. tombol Back lalu
                    // data diganti) bukan pengulangan: jangan diam-diam
                    // mengembalikan booking lama.
                    $this->ensureSameData($existing, $data);

                    return ['booking' => $existing, 'tracking_token' => null, 'duplicate' => true];
                }
            }

            $car = Car::query()
                ->whereKey($data['car_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if ($car === null) {
                throw ValidationException::withMessages([
                    'car_id' => 'Kendaraan tidak tersedia untuk dipesan.',
                ]);
            }

            $pickupDate = Carbon::parse($data['pickup_date'])->startOfDay();
            $returnDate = Carbon::parse($data['return_date'])->startOfDay();

            if ($pickupDate->gt(today()->addYear())) {
                throw ValidationException::withMessages([
                    'pickup_date' => 'Tanggal pengambilan maksimal 1 tahun dari hari ini. Untuk jadwal lebih jauh, silakan hubungi admin.',
                ]);
            }

            if ($pickupDate->diffInDays($returnDate) > 365) {
                throw ValidationException::withMessages([
                    'return_date' => 'Durasi sewa tidak boleh melebihi 365 hari.',
                ]);
            }

            if (! $this->availability->isAvailable($car->id, $pickupDate, $returnDate)) {
                throw ValidationException::withMessages([
                    'pickup_date' => 'Kendaraan sudah memiliki booking pada rentang tanggal tersebut.',
                ]);
            }

            $this->ensureHoldLimitsNotExceeded($data['customer_whatsapp']);

            // Booking publik hanya menaut ke pelanggan tersimpan yang cocok.
            // Data pelanggan TIDAK diperbarui dari booking publik sebelum admin
            // memverifikasi; pembaruan hanya lewat Data Pelanggan admin.
            $customer = Customer::query()
                ->whereIn('whatsapp', Customer::whatsappVariantsFor($data['customer_whatsapp']))
                ->first();

            $pricing = $car->pricing;
            if ($pricing === null) {
                throw ValidationException::withMessages([
                    'car_id' => 'Harga kendaraan belum tersedia. Silakan hubungi admin.',
                ]);
            }

            $days = max(1, (int) $pickupDate->diffInDays($returnDate));
            $calculation = $this->pricing->calculate($pricing, $days, $data['service_type']);
            $trackingToken = Str::random(64);

            $booking = Booking::query()->create([
                'reference' => $this->references->next(),
                'car_id' => $car->id,
                'customer_id' => $customer?->id,
                'service_type' => $data['service_type'],
                'pickup_date' => $pickupDate,
                'return_date' => $returnDate,
                'pickup_location' => $data['pickup_location'],
                'return_location' => $data['return_location'],
                'customer_name' => $data['customer_name'],
                'customer_whatsapp' => $data['customer_whatsapp'],
                'customer_email' => $data['customer_email'] ?? null,
                'customer_notes' => $data['customer_notes'] ?? null,
                'customer_instagram' => $data['customer_instagram'] ?? null,
                'customer_tiktok' => $data['customer_tiktok'] ?? null,
                'emergency_contact_name' => $data['emergency_contact_name'] ?? null,
                'emergency_contact_relation' => $data['emergency_contact_relation'] ?? null,
                'emergency_contact_phone' => $data['emergency_contact_phone'] ?? null,
                'status' => BookingStatus::PendingReview,
                'total_price' => $calculation['total'],
                'pricing_snapshot' => [
                    'currency' => 'IDR',
                    'service_type' => $data['service_type'],
                    'duration_days' => $calculation['days'],
                    'tariffs' => $calculation['items'],
                    'covered_days' => $calculation['covered_days'],
                    'price_capped' => $calculation['price_capped'],
                    'cap_note' => $calculation['cap_note'],
                    'total' => $calculation['total'],
                ],
                'tracking_token_hash' => hash('sha256', $trackingToken),
                'idempotency_key' => $idempotencyKey,
                'expires_at' => now()->addHours((int) config('booking.hold_hours', 24)),
            ]);

            return [
                'booking' => $booking,
                'tracking_token' => $trackingToken,
                'duplicate' => false,
            ];
        }, attempts: 3);
    }

    /**
     * Satu nomor WhatsApp hanya boleh punya sejumlah booking publik yang
     * masih menahan tanggal, dan total antrean publik juga dibatasi
     * supaya banyak nomor palsu tidak menahan armada tanpa batas.
     * Booking terkonfirmasi dan hold yang sudah lewat tidak dihitung.
     */
    private function ensureHoldLimitsNotExceeded(string $whatsapp): void
    {
        $limit = max(1, (int) config('booking.max_active_holds_per_whatsapp', 3));
        $normalized = Customer::normalizeWhatsapp($whatsapp);

        $activeHolds = Booking::query()
            ->whereIn('status', [
                BookingStatus::PendingReview->value,
                BookingStatus::AwaitingPayment->value,
                BookingStatus::PaymentVerification->value,
            ])
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', now())
            ->pluck('customer_whatsapp')
            ->filter(fn ($stored): bool => Customer::normalizeWhatsapp($stored) === $normalized)
            ->count();

        if ($activeHolds >= $limit) {
            throw ValidationException::withMessages([
                'customer_whatsapp' => 'Nomor WhatsApp ini sudah memiliki '.$limit.' booking yang sedang ditahan dan menunggu konfirmasi admin. Selesaikan atau tunggu booking tersebut kedaluwarsa terlebih dahulu, atau hubungi admin bila memang membutuhkan lebih banyak unit.',
            ]);
        }

        $globalLimit = max(1, (int) config('booking.max_active_public_holds', 30));
        $publicHolds = Booking::query()
            ->where('status', BookingStatus::PendingReview->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', now())
            ->count();

        if ($publicHolds >= $globalLimit) {
            throw ValidationException::withMessages([
                'customer_whatsapp' => 'Antrean booking online yang menunggu konfirmasi admin sedang penuh sementara, jadi booking belum terkirim dan tanggal belum ditahan. Silakan hubungi admin lewat WhatsApp untuk dibantu, atau coba lagi nanti setelah antrean berkurang.',
            ]);
        }
    }

    /**
     * Sidik jari isian booking (tanpa kunci idempotensi) untuk membedakan
     * pengiriman ulang yang sama persis dari isian yang sudah diubah.
     *
     * @param  array<string, mixed>  $data
     */
    public static function dataFingerprint(array $data): string
    {
        $fields = [
            'car_id', 'service_type', 'pickup_date', 'return_date',
            'pickup_location', 'return_location', 'customer_name',
            'customer_whatsapp', 'customer_email', 'customer_notes',
            'customer_instagram', 'customer_tiktok', 'emergency_contact_name',
            'emergency_contact_relation', 'emergency_contact_phone',
        ];
        $canonical = [];
        foreach ($fields as $field) {
            $value = $data[$field] ?? null;
            if (is_string($value)) {
                $value = trim($value);
                $value = $value === '' ? null : $value;
            }
            if (in_array($field, ['pickup_date', 'return_date'], true) && is_string($value)) {
                try {
                    $value = Carbon::parse($value)->toDateString();
                } catch (Throwable) {
                    // Biarkan apa adanya; validasi tanggal menangani format salah.
                }
            }
            if ($field === 'car_id' && $value !== null) {
                $value = (int) $value;
            }
            if (in_array($field, ['customer_whatsapp', 'emergency_contact_phone'], true) && is_string($value)) {
                $value = Customer::normalizeWhatsapp($value);
            }
            if (in_array($field, ['customer_instagram', 'customer_tiktok'], true) && is_string($value)) {
                $value = Customer::normalizeSocialUsername(
                    $value,
                    $field === 'customer_instagram' ? 'instagram' : 'tiktok',
                );
            }
            $canonical[$field] = $value;
        }

        return hash('sha256', (string) json_encode($canonical));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function ensureSameData(Booking $existing, array $data): void
    {
        $existingData = [
            'car_id' => $existing->car_id,
            'service_type' => $existing->service_type,
            'pickup_date' => $existing->pickup_date->toDateString(),
            'return_date' => $existing->return_date->toDateString(),
            'pickup_location' => $existing->pickup_location,
            'return_location' => $existing->return_location,
            'customer_name' => $existing->customer_name,
            'customer_whatsapp' => $existing->customer_whatsapp,
            'customer_email' => $existing->customer_email,
            'customer_notes' => $existing->customer_notes,
            'customer_instagram' => $existing->customer_instagram,
            'customer_tiktok' => $existing->customer_tiktok,
            'emergency_contact_name' => $existing->emergency_contact_name,
            'emergency_contact_relation' => $existing->emergency_contact_relation,
            'emergency_contact_phone' => $existing->emergency_contact_phone,
        ];

        if (! hash_equals(self::dataFingerprint($existingData), self::dataFingerprint($data))) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Form ini sudah dipakai untuk booking '.$existing->reference.' dengan data yang berbeda, jadi perubahan Anda belum terkirim. Periksa kembali isian di bawah ini, lalu kirim lagi sebagai booking baru bila memang ingin membuat booking lain.',
            ]);
        }
    }
}
