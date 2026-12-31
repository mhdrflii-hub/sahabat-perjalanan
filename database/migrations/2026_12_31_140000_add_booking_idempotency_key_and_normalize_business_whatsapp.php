<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bookings') && ! Schema::hasColumn('bookings', 'idempotency_key')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->string('idempotency_key', 80)->nullable()->unique()->after('tracking_token_hash');
            });
        }

        // Nomor WhatsApp bisnis lama format 8xxx/08xxx dinormalisasi ke
        // 628xxx supaya tombol wa.me tidak rusak.
        if (Schema::hasTable('settings')) {
            $value = DB::table('settings')->where('key', 'whatsapp')->value('value');
            if (is_string($value) && trim($value) !== '') {
                $digits = preg_replace('/\D+/', '', $value);
                if (is_string($digits)) {
                    if (str_starts_with($digits, '0')) {
                        $digits = '62'.substr($digits, 1);
                    } elseif (str_starts_with($digits, '8')) {
                        $digits = '62'.$digits;
                    }
                    if (preg_match('/^628\d{8,11}$/', $digits) === 1 && $digits !== $value) {
                        DB::table('settings')->where('key', 'whatsapp')->update(['value' => $digits]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bookings') && Schema::hasColumn('bookings', 'idempotency_key')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->dropUnique(['idempotency_key']);
                $table->dropColumn('idempotency_key');
            });
        }
        // Nilai WhatsApp yang sudah ternormalisasi tidak dikembalikan.
    }
};
