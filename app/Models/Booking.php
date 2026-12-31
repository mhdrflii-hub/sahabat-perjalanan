<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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
    'expires_at',
    'admin_note',
    'admin_note_history',
])]
class Booking extends Model
{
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

    public function customerStatusLabel(): string
    {
        return $this->effectiveStatus()->customerLabel();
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
