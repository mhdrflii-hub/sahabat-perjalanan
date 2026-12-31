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
            'properties' => $this->redact($properties),
            'ip_address' => request()->ip(),
        ]);
    }

    /**
     * Nilai sensitif (rekening, kata sandi, token) tidak dicatat apa adanya.
     *
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private function redact(array $properties): array
    {
        foreach ($properties as $key => $value) {
            if (is_array($value)) {
                $properties[$key] = $this->redact($value);
            } elseif (is_string($key)
                && preg_match('/bank_account|password|token|secret/i', $key) === 1
                && $value !== null && $value !== '') {
                $properties[$key] = '[disembunyikan]';
            }
        }

        return $properties;
    }
}
