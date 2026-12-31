<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kolom ternormalisasi membuat daftar pelanggan turunan bisa
        // diagregat/dipaginasi di database per orang, bukan memuat
        // 500 booking terakhir lalu mengelompokkan di memori.
        if (Schema::hasTable('bookings') && ! Schema::hasColumn('bookings', 'customer_whatsapp_normalized')) {
            Schema::table('bookings', function (Blueprint $table): void {
                $table->string('customer_whatsapp_normalized', 25)->nullable()->index();
            });
        }
        if (Schema::hasTable('bookings') && Schema::hasColumn('bookings', 'customer_whatsapp_normalized')) {
            DB::table('bookings')->orderBy('id')->chunkById(500, function ($bookings): void {
                foreach ($bookings as $booking) {
                    $normalized = self::normalizeWhatsapp($booking->customer_whatsapp);
                    if ($normalized !== $booking->customer_whatsapp_normalized) {
                        DB::table('bookings')->where('id', $booking->id)
                            ->update(['customer_whatsapp_normalized' => $normalized === '' ? null : $normalized]);
                    }
                }
            });
        }

        // Susulan unique WhatsApp pelanggan: normalisasi + pasang index
        // bila duplikat sudah bersih. Bila masih duplikat, deploy tidak
        // gagal; setelah dibersihkan jalankan perintah yang bisa diulang
        // `php artisan customers:ensure-whatsapp-unique`.
        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'whatsapp')) {
            // Migration pembersih (200000) berjalan sesudah ini, jadi
            // migration ini sendiri wajib aman terhadap dua nilai
            // kosong/non-digit/invalid: nilai seperti itu menjadi null
            // (boleh berulang pada index unik) sebelum index dipasang.
            // Tanpa ini CREATE UNIQUE INDEX gagal dan deploy berhenti.
            self::ensureWhatsappColumnNullable();
            $rows = DB::table('customers')->orderBy('id')->get(['id', 'whatsapp']);
            $seen = [];
            $hasDuplicates = false;
            foreach ($rows as $row) {
                $normalized = self::normalizeWhatsapp($row->whatsapp);
                if (! self::isValidWhatsapp($normalized)) {
                    continue;
                }
                if (isset($seen[$normalized])) {
                    $hasDuplicates = true;
                    break;
                }
                $seen[$normalized] = true;
            }
            foreach ($rows as $row) {
                $normalized = self::normalizeWhatsapp($row->whatsapp);
                if (! self::isValidWhatsapp($normalized)) {
                    if ($row->whatsapp !== null) {
                        DB::table('customers')->where('id', $row->id)->update(['whatsapp' => null]);
                    }
                } elseif (! $hasDuplicates && $normalized !== $row->whatsapp) {
                    DB::table('customers')->where('id', $row->id)->update(['whatsapp' => $normalized]);
                }
            }
            if (! $hasDuplicates && ! self::hasUniqueWhatsappIndex()) {
                Schema::table('customers', function (Blueprint $table): void {
                    $table->unique('whatsapp', 'customers_whatsapp_unique');
                });
            }
        }

        // Identitas Alphard/Hiace stabil case-insensitive: varian huruf
        // besar/kecil atau spasi pada data lama tetap dikenali, slug/nama
        // dikanonikkan, dan tarifnya ditegakkan lagi.
        if (Schema::hasTable('cars') && Schema::hasTable('pricings')) {
            foreach (DB::table('cars')->orderBy('id')->get(['id', 'name', 'slug']) as $car) {
                $identity = self::fleetIdentity($car->name, $car->slug);
                if ($identity === null) {
                    continue;
                }
                [$canonicalName, $canonicalSlug, $prices] = $identity;
                $slugTaken = DB::table('cars')->where('slug', $canonicalSlug)
                    ->where('id', '!=', $car->id)->exists();
                DB::table('cars')->where('id', $car->id)->update([
                    'name' => $canonicalName,
                    // Jangan tabrak slug mobil lain; tarif tetap ditegakkan
                    // dan model mengenali identitas dari nama kanonis.
                    'slug' => $slugTaken ? $car->slug : $canonicalSlug,
                    'updated_at' => now(),
                ]);
                DB::table('pricings')->updateOrInsert(
                    ['car_id' => $car->id],
                    [...$prices, 'updated_at' => now()],
                );
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bookings') && Schema::hasColumn('bookings', 'customer_whatsapp_normalized')) {
            Schema::table('bookings', function (Blueprint $table): void {
                $table->dropColumn('customer_whatsapp_normalized');
            });
        }
        // Index unik WhatsApp dan tarif Alphard/Hiace sengaja tidak
        // dikembalikan: rollback tidak boleh membuka lagi duplikat
        // atau tarif yang memang dilarang keputusan pemilik.
    }

    private static function normalizeWhatsapp(mixed $phone): string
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

    private static function isValidWhatsapp(string $normalized): bool
    {
        return preg_match('/^628\d{8,11}$/', $normalized) === 1;
    }

    private static function ensureWhatsappColumnNullable(): void
    {
        foreach (Schema::getColumns('customers') as $column) {
            if (($column['name'] ?? null) === 'whatsapp' && ! ($column['nullable'] ?? false)) {
                if (self::hasUniqueWhatsappIndex()) {
                    Schema::table('customers', function (Blueprint $table): void {
                        $table->dropUnique('customers_whatsapp_unique');
                    });
                }
                Schema::table('customers', function (Blueprint $table): void {
                    $table->string('whatsapp', 30)->nullable()->change();
                });
                break;
            }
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

    /** @return array{string, string, array<string, ?int>}|null */
    private static function fleetIdentity(?string $name, ?string $slug): ?array
    {
        $key = fn (?string $value): string => trim(preg_replace(
            '/[^a-z0-9]+/',
            '-',
            strtolower(trim((string) $value)),
        ) ?? '', '-');
        $keys = [$key($slug), $key($name)];
        $nullPrices = [
            'daily_price' => null, 'weekly_price' => null, 'monthly_price' => null,
            'driver_daily_price' => null, 'driver_weekly_price' => null,
            'driver_monthly_price' => null,
        ];
        if (array_intersect($keys, ['alphard', 'alphard-g']) !== []) {
            return ['Alphard G', 'alphard-g', [...$nullPrices, 'monthly_price' => 45000000]];
        }
        if (array_intersect($keys, ['hiace', 'toyota-hiace']) !== []) {
            return ['Hiace', 'hiace', $nullPrices];
        }

        return null;
    }
};
