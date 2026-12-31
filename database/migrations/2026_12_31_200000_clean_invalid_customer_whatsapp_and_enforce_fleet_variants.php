<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->cleanCustomerWhatsapp();
        $this->enforceFleetVariants();
    }

    public function down(): void
    {
        // Nomor invalid yang dikosongkan dan tarif Alphard/Hiace yang
        // dikunci sengaja tidak dikembalikan oleh rollback.
    }

    private function cleanCustomerWhatsapp(): void
    {
        if (! Schema::hasTable('customers') || ! Schema::hasColumn('customers', 'whatsapp')) {
            return;
        }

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
                // Kosong/non-digit/invalid menjadi null (boleh berulang
                // pada index unik), bukan membuat deploy gagal.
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

    private function enforceFleetVariants(): void
    {
        if (! Schema::hasTable('cars') || ! Schema::hasTable('pricings')) {
            return;
        }

        $columns = ['id', 'name', 'slug'];
        foreach (['make', 'model'] as $column) {
            if (Schema::hasColumn('cars', $column)) {
                $columns[] = $column;
            }
        }

        foreach (DB::table('cars')->orderBy('id')->get($columns) as $car) {
            $values = [$car->name ?? null, $car->slug ?? null, $car->make ?? null, $car->model ?? null];
            $prices = null;
            if (self::identityContains($values, 'alphard')) {
                $prices = [...self::nullPrices(), 'monthly_price' => 45000000];
            } elseif (self::identityContains($values, 'hiace')) {
                $prices = self::nullPrices();
            }
            if ($prices === null) {
                continue;
            }
            // Nama varian dipertahankan; hanya tarifnya yang dikunci.
            DB::table('pricings')->updateOrInsert(
                ['car_id' => $car->id],
                [...$prices, 'updated_at' => now()],
            );
        }
    }

    /** @return array<string, null> */
    private static function nullPrices(): array
    {
        return [
            'daily_price' => null, 'weekly_price' => null, 'monthly_price' => null,
            'driver_daily_price' => null, 'driver_weekly_price' => null,
            'driver_monthly_price' => null,
        ];
    }

    /** @param list<?string> $values */
    private static function identityContains(array $values, string $needle): bool
    {
        foreach ($values as $value) {
            $key = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(trim((string) $value))) ?? '', '-');
            if (in_array($needle, array_filter(explode('-', $key)), true)
                || str_starts_with(str_replace('-', '', $key), $needle)) {
                return true;
            }
        }

        return false;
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

    private static function hasUniqueWhatsappIndex(): bool
    {
        foreach (Schema::getIndexes('customers') as $index) {
            if (($index['name'] ?? null) === 'customers_whatsapp_unique') {
                return true;
            }
        }

        return false;
    }
};
