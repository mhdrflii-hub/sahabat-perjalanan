<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Normalisasi nomor WhatsApp pelanggan lama ke format 628...
        // supaya unique index benar-benar mencegah duplikat antar format.
        if (Schema::hasTable('customers')) {
            DB::table('customers')->orderBy('id')->chunkById(200, function ($customers): void {
                foreach ($customers as $customer) {
                    $normalized = self::normalizeWhatsapp($customer->whatsapp);
                    if ($normalized !== '' && $normalized !== $customer->whatsapp) {
                        DB::table('customers')->where('id', $customer->id)
                            ->update(['whatsapp' => $normalized]);
                    }
                }
            });

            // Unique hanya dipasang bila data existing bersih dari duplikat
            // ternormalisasi; bila masih ada duplikat, deploy tidak gagal
            // dan admin membersihkannya dulu dari Data Pelanggan.
            $hasDuplicates = DB::table('customers')
                ->select('whatsapp')
                ->groupBy('whatsapp')
                ->havingRaw('COUNT(*) > 1')
                ->exists();

            if (! $hasDuplicates && ! self::hasUniqueWhatsappIndex()) {
                Schema::table('customers', function (Blueprint $table): void {
                    $table->unique('whatsapp', 'customers_whatsapp_unique');
                });
            }
        }

        // Harga 0/negatif lama = tarif tidak tersedia. Jadikan null;
        // harga positif editan admin tidak diubah.
        if (Schema::hasTable('pricings')) {
            foreach (['daily_price', 'weekly_price', 'monthly_price', 'driver_daily_price', 'driver_weekly_price', 'driver_monthly_price'] as $field) {
                if (Schema::hasColumn('pricings', $field)) {
                    DB::table('pricings')->where($field, '<=', 0)->update([$field => null]);
                }
            }
        }
    }

    public function down(): void
    {
        // Normalisasi nomor dan harga null tidak dibalik (data lama tidak
        // bisa dipulihkan); hanya unique index yang dilepas.
        if (Schema::hasTable('customers') && self::hasUniqueWhatsappIndex()) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->dropUnique('customers_whatsapp_unique');
            });
        }
    }

    private static function hasUniqueWhatsappIndex(): bool
    {
        foreach (Schema::getIndexes('customers') as $index) {
            if (($index['name'] ?? null) === 'customers_whatsapp_unique') {
                return true;
            }
        }

        return false;
    }

    private static function normalizeWhatsapp(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }
        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }
};
