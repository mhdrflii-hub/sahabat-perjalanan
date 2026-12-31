<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ActivityLogger
{
    /**
     * @param array<string, mixed> $properties
     */
    public function record(
        string $event,
        string $description,
        ?Model $subject = null,
        array $properties = [],
    ): void {
        ActivityLog::query()->create([
            'user_id' => Auth::id(),
            'event' => $event,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'properties' => $this->redact($properties, $event),
            'ip_address' => request()->ip(),
        ]);
    }

    /**
     * Nilai sensitif (rekening, kata sandi, token, nomor SIM/WhatsApp,
     * catatan admin, dan PII lain) tidak dicatat apa adanya.
     *
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private function redact(array $properties, string $event = ''): array
    {
        foreach ($properties as $key => $value) {
            if (is_array($value)) {
                $properties[$key] = $this->redact($value, $event);
            } elseif (is_string($key)
                && preg_match('/bank|password|token|secret|license_number|whatsapp|admin_notes|phone|email|ktp|sim_|nik|address|proof|instagram|tiktok|emergency_contact|customer_name|original_name/i', $key) === 1
                && $value !== null && $value !== ''
                // Kontak bisnis yang memang publik di website boleh
                // tercatat apa adanya pada log perubahan pengaturan.
                && ! ($event === 'settings.updated'
                    && in_array($key, ['whatsapp', 'business_address', 'business_email'], true))) {
                $properties[$key] = '[disembunyikan]';
            }
        }

        return $properties;
    }
}
