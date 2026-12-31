<?php

namespace App\Services;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;

/**
 * Draft isian booking berisi data pribadi, jadi dibatasi ketat:
 * hanya untuk mobil yang sedang diisi, umur maksimal 30 menit,
 * diperbarui setiap pelanggan mengubah isian, dan dihapus begitu
 * booking tercatat. Draft mobil lain tidak pernah mengisi form ini.
 */
class BookingDraftService
{
    public const SESSION_KEY = 'booking_drafts';

    public const TTL_MINUTES = 30;

    /** @var list<string> */
    public const FIELDS = [
        'service_type', 'pickup_date', 'return_date', 'pickup_location',
        'return_location', 'customer_name', 'customer_whatsapp',
        'customer_email', 'customer_instagram', 'customer_tiktok',
        'emergency_contact_name', 'emergency_contact_relation',
        'emergency_contact_phone', 'customer_notes', 'requirements_confirmed',
    ];

    /** @param array<string, mixed> $input */
    public function remember(Session $session, int $carId, array $input): void
    {
        $draft = $this->sanitize($input);
        $drafts = $this->all($session);

        if ($draft === []) {
            unset($drafts[$carId]);
        } else {
            $drafts[$carId] = [
                'input' => $draft,
                'saved_at' => now()->timestamp,
            ];
        }

        $session->put(self::SESSION_KEY, $drafts);
        // Format lama (satu draft untuk semua mobil) tidak dipakai lagi.
        $session->forget('booking_draft_input');
    }

    /** @return array<string, mixed>|null */
    public function inputFor(Session $session, int $carId): ?array
    {
        $drafts = $this->all($session);
        $draft = $drafts[$carId]['input'] ?? null;

        return is_array($draft) && $draft !== [] ? $draft : null;
    }

    public function forget(Session $session, int $carId): void
    {
        $drafts = $this->all($session);
        unset($drafts[$carId]);
        $session->put(self::SESSION_KEY, $drafts);
        $session->forget('booking_draft_input');
    }

    /**
     * Hanya field booking bernilai skalar dengan panjang wajar yang
     * disimpan; token CSRF/kunci idempotensi tidak pernah ikut.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function sanitize(array $input): array
    {
        $draft = [];
        foreach (self::FIELDS as $field) {
            $value = $input[$field] ?? null;
            if (is_scalar($value) && $value !== '' && strlen((string) $value) <= 2000) {
                $draft[$field] = $value;
            }
        }

        return $draft;
    }

    public function rememberFromRequest(Request $request): bool
    {
        $carId = $request->input('car_id');
        if (! is_numeric($carId) || (int) $carId < 1 || ! $request->hasSession()) {
            return false;
        }

        $this->remember($request->session(), (int) $carId, $request->all());

        return true;
    }

    /** @return array<int, array{input: array<string, mixed>, saved_at: int}> */
    private function all(Session $session): array
    {
        $stored = $session->get(self::SESSION_KEY, []);
        if (! is_array($stored)) {
            return [];
        }

        $cutoff = now()->subMinutes(self::TTL_MINUTES)->timestamp;
        $drafts = [];
        foreach ($stored as $carId => $draft) {
            if (! is_numeric($carId) || ! is_array($draft) || ! is_array($draft['input'] ?? null)) {
                continue;
            }
            $savedAt = $draft['saved_at'] ?? null;
            if (! is_int($savedAt) || $savedAt < $cutoff) {
                continue;
            }
            $input = $this->sanitize($draft['input']);
            if ($input !== []) {
                $drafts[(int) $carId] = ['input' => $input, 'saved_at' => $savedAt];
            }
        }

        if ($drafts !== $stored) {
            $session->put(self::SESSION_KEY, $drafts);
        }

        return $drafts;
    }
}
