<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Car;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PaymentService
{
    private const EXPIRED_HOLD_MESSAGE = 'Masa penahanan booking telah berakhir. Silakan buat booking baru.';

    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly AvailabilityService $availability,
    ) {}

    public function submitProof(Booking $booking, string $token, UploadedFile $proof): Payment
    {
        $path = null;

        try {
            $payment = DB::transaction(function () use ($booking, $token, $proof, &$path): ?Payment {
                $lockedBooking = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();

                abort_unless($lockedBooking->hasValidTrackingToken($token), 404);

                if ($lockedBooking->status !== BookingStatus::AwaitingPayment) {
                    throw ValidationException::withMessages([
                        'proof' => 'Bukti pembayaran hanya dapat dikirim setelah booking disetujui admin.',
                    ]);
                }

                if ($this->holdHasExpired($lockedBooking)) {
                    $this->expireBookingAndPendingPayments($lockedBooking);

                    return null;
                }

                $previousBookingStatus = $lockedBooking->status->value;

                $path = $proof->store('payment-proofs', 'private');
                if (! is_string($path) || $path === '') {
                    throw new RuntimeException('Bukti pembayaran gagal disimpan.');
                }

                $payment = $lockedBooking->payments()->create([
                    'amount' => $lockedBooking->total_price,
                    'proof_path' => $path,
                    'status' => PaymentStatus::Pending,
                ]);

                $lockedBooking->status = BookingStatus::PaymentVerification;
                $lockedBooking->save();
                $this->activity->record(
                    'payment.proof_uploaded',
                    'Bukti pembayaran booking '.$lockedBooking->reference.' diterima.',
                    $payment,
                    [
                        'before' => ['booking_status' => $previousBookingStatus],
                        'after' => [
                            'booking_status' => $lockedBooking->status->value,
                            'payment_status' => $payment->status->value,
                            'amount' => $payment->amount,
                        ],
                    ],
                );

                return $payment;
            }, attempts: 1);
        } catch (Throwable $exception) {
            if (is_string($path)) {
                Storage::disk('private')->delete($path);
            }

            throw $exception;
        }

        if ($payment === null) {
            throw ValidationException::withMessages([
                'proof' => self::EXPIRED_HOLD_MESSAGE,
            ]);
        }

        return $payment;
    }

    public function verify(Payment $payment, User $admin): Payment
    {
        $verifiedPayment = DB::transaction(function () use ($payment, $admin): ?Payment {
            $booking = Booking::query()->whereKey($payment->booking_id)->lockForUpdate()->firstOrFail();
            $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->status !== PaymentStatus::Pending
                || $booking->status !== BookingStatus::PaymentVerification) {
                throw ValidationException::withMessages([
                    'payment' => 'Pembayaran ini tidak sedang menunggu verifikasi.',
                ]);
            }

            if ($this->holdHasExpired($booking)) {
                $this->expireBookingAndPendingPayments($booking);

                return null;
            }

            $car = Car::query()->whereKey($booking->car_id)->lockForUpdate()->firstOrFail();
            $pickupDate = Carbon::parse($booking->pickup_date)->startOfDay();
            $returnDate = Carbon::parse($booking->return_date)->startOfDay();

            if (! $car->is_active
                || ! $this->availability->isAvailable(
                    $car->id,
                    $pickupDate,
                    $returnDate,
                    $booking->id,
                )) {
                throw ValidationException::withMessages([
                    'payment' => 'Kendaraan tidak lagi tersedia pada jadwal tersebut. Pembayaran tidak dapat disetujui.',
                ]);
            }

            $before = [
                'payment_status' => $lockedPayment->status->value,
                'booking_status' => $booking->status->value,
            ];

            $lockedPayment->status = PaymentStatus::Verified;
            $lockedPayment->verified_by = $admin->id;
            $lockedPayment->verified_at = now();
            $lockedPayment->save();

            $booking->status = BookingStatus::Confirmed;
            $booking->save();
            $this->activity->record(
                'payment.verified',
                'Pembayaran booking '.$booking->reference.' diverifikasi.',
                $lockedPayment,
                [
                    'before' => $before,
                    'after' => [
                        'payment_status' => $lockedPayment->status->value,
                        'booking_status' => $booking->status->value,
                        'amount' => $lockedPayment->amount,
                    ],
                ],
            );

            return $lockedPayment;
        }, attempts: 3);

        if ($verifiedPayment === null) {
            throw ValidationException::withMessages([
                'payment' => self::EXPIRED_HOLD_MESSAGE,
            ]);
        }

        return $verifiedPayment;
    }

    public function reject(Payment $payment, User $admin, string $adminNote): Payment
    {
        $rejectedPayment = DB::transaction(function () use ($payment, $admin, $adminNote): ?Payment {
            $booking = Booking::query()->whereKey($payment->booking_id)->lockForUpdate()->firstOrFail();
            $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->status !== PaymentStatus::Pending
                || $booking->status !== BookingStatus::PaymentVerification) {
                throw ValidationException::withMessages([
                    'payment' => 'Pembayaran ini tidak sedang menunggu verifikasi.',
                ]);
            }

            if ($this->holdHasExpired($booking)) {
                $this->expireBookingAndPendingPayments($booking);

                return null;
            }

            $before = [
                'payment_status' => $lockedPayment->status->value,
                'booking_status' => $booking->status->value,
            ];

            $lockedPayment->status = PaymentStatus::Rejected;
            $lockedPayment->admin_note = $adminNote;
            $lockedPayment->verified_by = $admin->id;
            $lockedPayment->verified_at = now();
            $lockedPayment->save();

            $booking->status = BookingStatus::AwaitingPayment;
            $booking->recordAdminNote($adminNote);
            $booking->save();
            $this->activity->record(
                'payment.rejected',
                'Pembayaran booking '.$booking->reference.' ditolak.',
                $lockedPayment,
                [
                    'before' => $before,
                    'after' => [
                        'payment_status' => $lockedPayment->status->value,
                        'booking_status' => $booking->status->value,
                    ],
                ],
            );

            return $lockedPayment;
        }, attempts: 3);

        if ($rejectedPayment === null) {
            throw ValidationException::withMessages([
                'payment' => self::EXPIRED_HOLD_MESSAGE,
            ]);
        }

        return $rejectedPayment;
    }

    public function proofResponse(Payment $payment): StreamedResponse|\Illuminate\Http\Response
    {
        if (empty($payment->proof_path)) { return response('Bukti pembayaran belum tersedia untuk pembayaran ini.', 404)->header('Content-Type', 'text/plain; charset=UTF-8'); } $proofDisk = null; foreach (['private', 'local', 'public'] as $disk) { try { if (Storage::disk($disk)->exists($payment->proof_path)) { $proofDisk = $disk; break; } } catch (Throwable) { } } if ($proofDisk === null) { return response('File bukti pembayaran tidak ditemukan di server. Silakan minta pelanggan mengunggah ulang bukti pembayaran.', 404)->header('Content-Type', 'text/plain; charset=UTF-8'); }

        try { $mime = Storage::disk($proofDisk)->mimeType($payment->proof_path) ?: 'application/octet-stream'; return Storage::disk($proofDisk)->response($payment->proof_path, null, ['Content-Type' => $mime, 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']); } catch (Throwable) { return response('File bukti pembayaran tidak ditemukan di server.', 404)->header('Content-Type', 'text/plain; charset=UTF-8'); }
    }

    private function holdHasExpired(Booking $booking): bool
    {
        return $booking->expires_at === null
            || $booking->expires_at->lessThanOrEqualTo(now());
    }

    private function expireBookingAndPendingPayments(Booking $booking): void
    {
        $booking->status = BookingStatus::Expired;
        $booking->save();

        $booking->payments()
            ->where('status', PaymentStatus::Pending->value)
            ->lockForUpdate()
            ->get()
            ->each(function (Payment $payment): void {
                $payment->status = PaymentStatus::Expired;
                $payment->admin_note = self::EXPIRED_HOLD_MESSAGE;
                $payment->save();
            });
    }
}
