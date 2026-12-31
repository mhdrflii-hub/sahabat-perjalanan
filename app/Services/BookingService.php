<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Car;
use App\Models\Customer;
use Illuminate\Support\Carbon;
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
     * @return array{booking: Booking, tracking_token: string}
     */
    public function create(array $data): array
    {
        $result = DB::transaction(function () use ($data): array {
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
                    'total' => $calculation['total'],
                ],
                'tracking_token_hash' => hash('sha256', $trackingToken),
                'expires_at' => now()->addHours((int) config('booking.hold_hours', 24)),
            ]);

            return [
                'booking' => $booking,
                'tracking_token' => $trackingToken,
            ];
        }, attempts: 3);

        try {
            $this->notifications->notifyAdmins($result['booking']);
        } catch (Throwable $exception) {
            Log::error('Booking notification could not be persisted.', [
                'booking_id' => $result['booking']->getKey(),
                'exception_class' => $exception::class,
            ]);
        }

        return $result;
    }
}
