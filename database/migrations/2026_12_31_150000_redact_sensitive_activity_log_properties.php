<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Log lama dapat memuat PII driver/pelanggan (nomor SIM, WhatsApp,
     * catatan admin) dari sebelum redaksi ActivityLogger diperluas.
     * Samarkan nilai sensitifnya tanpa menghapus baris log.
     */
    public function up(): void
    {
        if (! Schema::hasTable('activity_logs')) {
            return;
        }

        DB::table('activity_logs')
            ->whereNotNull('properties')
            ->orderBy('id')
            ->chunkById(200, function ($logs): void {
                foreach ($logs as $log) {
                    $properties = json_decode((string) $log->properties, true);
                    if (! is_array($properties)) {
                        continue;
                    }

                    $redacted = $this->redact($properties);
                    if ($redacted !== $properties) {
                        DB::table('activity_logs')
                            ->where('id', $log->id)
                            ->update(['properties' => json_encode($redacted)]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Redaksi tidak dapat dibalikkan dan memang disengaja.
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private function redact(array $properties): array
    {
        foreach ($properties as $key => $value) {
            if (is_array($value)) {
                $properties[$key] = $this->redact($value);
            } elseif (is_string($key)
                && preg_match('/bank|password|token|secret|license_number|whatsapp|admin_notes|phone|email|ktp|sim_|nik|address|proof/i', $key) === 1
                && $value !== null && $value !== '') {
                $properties[$key] = '[disembunyikan]';
            }
        }

        return $properties;
    }
};
