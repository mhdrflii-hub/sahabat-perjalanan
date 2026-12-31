<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'reference',
    'car_id',
    'customer_id',
    'driver_id',
    'service_type',
    'pickup_date',
    'return_date',
    'pickup_location',
    'return_location',
    'customer_name',
    'customer_whatsapp',
    'customer_email',
    'customer_notes',
    'customer_instagram',
    'customer_tiktok',
    'emergency_contact_name',
    'emergency_contact_relation',
    'emergency_contact_phone',
    'status',
    'total_price',
    'pricing_snapshot',
    'tracking_token_hash',
    'idempotency_key',
    'expires_at',
    'admin_note',
    'admin_note_history',
])]
class Booking extends Model
{
    protected $hidden = ['customer_whatsapp_normalized'];

    protected static function booted(): void
    {
        static::saving(function (Booking $booking): void {
            $normalized = Customer::normalizeWhatsapp($booking->customer_whatsapp);
            $booking->customer_whatsapp_normalized = $normalized === '' ? null : $normalized;
        });
    }

    /** Status tampil: hold yang lewat expires_at dianggap kedaluwarsa walau scheduler belum jalan. */
    public function effectiveStatus(): BookingStatus
    {
        if (in_array($this->status, [
            BookingStatus::PendingReview,
            BookingStatus::AwaitingPayment,
            BookingStatus::PaymentVerification,
        ], true)
            && ($this->expires_at === null || ! $this->expires_at->isFuture())) {
            return BookingStatus::Expired;
        }

        return $this->status;
    }

    /**
     * Saring berdasarkan status efektif (sama seperti effectiveStatus()):
     * hold yang batasnya kosong/lewat dihitung kedaluwarsa, bukan status
     * mentahnya di database.
     *
     * @param  Builder<Booking>  $query
     * @param  list<BookingStatus>  $statuses
     * @return Builder<Booking>
     */
    public function scopeWhereEffectiveStatusIn(Builder $query, array $statuses): Builder
    {
        $holdValues = [
            BookingStatus::PendingReview->value,
            BookingStatus::AwaitingPayment->value,
            BookingStatus::PaymentVerification->value,
        ];
        $values = array_map(fn (BookingStatus $status): string => $status->value, $statuses);
        $plainValues = array_values(array_diff($values, [...$holdValues, BookingStatus::Expired->value]));
        $wantedHolds = array_values(array_intersect($values, $holdValues));

        return $query->where(function (Builder $effective) use ($plainValues, $wantedHolds, $holdValues, $values): void {
            if ($plainValues !== []) {
                $effective->orWhereIn('status', $plainValues);
            }
            if ($wantedHolds !== []) {
                $effective->orWhere(function (Builder $hold) use ($wantedHolds): void {
                    $hold->whereIn('status', $wantedHolds)
                        ->whereNotNull('expires_at')
                        ->where('expires_at', '>', now());
                });
            }
            if (in_array(BookingStatus::Expired->value, $values, true)) {
                $effective->orWhere('status', BookingStatus::Expired->value)
                    ->orWhere(function (Builder $hold) use ($holdValues): void {
                        $hold->whereIn('status', $holdValues)
                            ->where(function (Builder $expiry): void {
                                $expiry->whereNull('expires_at')
                                    ->orWhere('expires_at', '<=', now());
                            });
                    });
            }
            if ($plainValues === [] && $wantedHolds === [] && ! in_array(BookingStatus::Expired->value, $values, true)) {
                $effective->whereRaw('1 = 0');
            }
        });
    }

    /**
     * Kebalikan scopeWhereEffectiveStatusIn(), untuk hitungan yang tidak
     * boleh menyertakan status efektif tertentu (mis. pembayaran pending
     * pada booking yang efektifnya sudah kedaluwarsa/ditolak/dibatalkan).
     *
     * @param  Builder<Booking>  $query
     * @param  list<BookingStatus>  $statuses
     * @return Builder<Booking>
     */
    public function scopeWhereEffectiveStatusNotIn(Builder $query, array $statuses): Builder
    {
        $all = BookingStatus::cases();
        $wanted = array_values(array_filter(
            $all,
            fn (BookingStatus $status): bool => ! in_array($status, $statuses, true),
        ));

        return $query->whereEffectiveStatusIn($wanted);
    }

    public function customerStatusLabel(): string
    {
        return $this->effectiveStatus()->customerLabel();
    }

    public function durationDays(): int
    {
        $snapshotDays = (int) ($this->pricing_snapshot['duration_days'] ?? 0);
        if ($snapshotDays > 0) {
            return $snapshotDays;
        }

        return max(1, (int) $this->pickup_date->diffInDays($this->return_date));
    }

    /** Hold masih berjalan dan batasnya masih di masa depan. */
    public function hasActiveHold(): bool
    {
        return in_array($this->status, [
            BookingStatus::PendingReview,
            BookingStatus::AwaitingPayment,
            BookingStatus::PaymentVerification,
        ], true) && $this->expires_at !== null && $this->expires_at->isFuture();
    }

    /** Label pembayaran yang aman dan jelas untuk pelanggan. */
    public function customerPaymentStatusLabel(): string
    {
        // Selalu nilai dari pembayaran TERBARU. Relasi yang sudah dimuat
        // urutannya tidak dijamin, jadi urutkan ulang berdasarkan id.
        $payments = $this->relationLoaded('payments')
            ? $this->payments->sortByDesc('id')->values()
            : $this->payments()->latest('id')->get();

        $latest = $payments->first();
        $effective = $this->effectiveStatus();

        // Hold kedaluwarsa/ditolak/dibatalkan tidak boleh menampilkan
        // "menunggu verifikasi" yang kontradiktif, kecuali pembayaran
        // memang sudah terverifikasi.
        if (in_array($effective, [BookingStatus::Expired, BookingStatus::Rejected, BookingStatus::Cancelled], true)
            && $latest?->status !== PaymentStatus::Verified) {
            return 'Tidak ada pembayaran yang perlu dilakukan';
        }

        if ($latest !== null) {
            return match ($latest->status) {
                PaymentStatus::Verified => 'Sudah dibayar (terverifikasi admin)',
                PaymentStatus::Pending => 'Menunggu verifikasi pembayaran',
                PaymentStatus::Rejected => 'Bukti pembayaran ditolak — hubungi admin',
                PaymentStatus::Expired => 'Pembayaran kedaluwarsa',
            };
        }

        return match ($effective) {
            BookingStatus::Confirmed, BookingStatus::Ongoing => 'Belum dibayar — bayar di tempat saat serah terima',
            BookingStatus::PendingReview, BookingStatus::AwaitingPayment, BookingStatus::PaymentVerification => 'Belum dibayar — menunggu konfirmasi admin, bayar di tempat',
            BookingStatus::Completed => 'Selesai — hubungi admin bila ada pertanyaan pembayaran',
            default => 'Tidak ada pembayaran yang perlu dilakukan',
        };
    }

    public function recordAdminNote(?string $note): void
    {
        $note = trim((string) $note);

        if ($note === '') {
            return;
        }

        $existingHistory = (string) ($this->admin_note_history ?? $this->admin_note ?? '');
        $this->admin_note = $note;
        $this->admin_note_history = $existingHistory === ''
            ? $note
            : $existingHistory."\n\n".$note;
    }

    protected function casts(): array
    {
        return [
            'pickup_date' => 'date',
            'return_date' => 'date',
            'expires_at' => 'datetime',
            'status' => BookingStatus::class,
            'pricing_snapshot' => 'array',
            'total_price' => 'integer',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function hasValidTrackingToken(string $token): bool
    {
        return hash_equals($this->tracking_token_hash, hash('sha256', $token));
    }
}
