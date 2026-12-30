<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Data penyewa tambahan (permintaan pemilik 30 Des 2026): akun
     * Instagram/TikTok dan kontak darurat keluarga. Semua opsional.
     */
    public function up(): void
    {
        $customerColumns = [
            'instagram', 'tiktok', 'emergency_contact_name',
            'emergency_contact_relation', 'emergency_contact_phone',
        ];
        $missing = array_filter($customerColumns, fn ($c) => ! Schema::hasColumn('customers', $c));
        if ($missing !== []) {
            Schema::table('customers', function (Blueprint $table) use ($missing) {
                foreach ($missing as $column) {
                    $table->string($column)->nullable();
                }
            });
        }

        $bookingColumns = [
            'customer_instagram', 'customer_tiktok', 'emergency_contact_name',
            'emergency_contact_relation', 'emergency_contact_phone',
        ];
        $missing = array_filter($bookingColumns, fn ($c) => ! Schema::hasColumn('bookings', $c));
        if ($missing !== []) {
            Schema::table('bookings', function (Blueprint $table) use ($missing) {
                foreach ($missing as $column) {
                    $table->string($column)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['instagram', 'tiktok', 'emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_phone'] as $column) {
            if (Schema::hasColumn('customers', $column)) {
                Schema::table('customers', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
        foreach (['customer_instagram', 'customer_tiktok', 'emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_phone'] as $column) {
            if (Schema::hasColumn('bookings', $column)) {
                Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
