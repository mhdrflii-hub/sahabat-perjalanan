<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Alphard G hanya booking online bulanan Rp45.000.000; harian dan
     * mingguan hubungi admin (null). Migration sinkronisasi armada
     * sebelumnya hanya menyamakan harga bulanan mobil lama, jadi pada
     * database berisi data harga harian/mingguan Alphard lama bisa
     * masih tertinggal. Tegakkan di sini tanpa menyentuh mobil lain
     * dan tanpa menghapus data apa pun.
     */
    public function up(): void
    {
        if (! Schema::hasTable('cars') || ! Schema::hasTable('pricings')) {
            return;
        }
        foreach (['daily_price', 'weekly_price', 'monthly_price'] as $column) {
            if (! Schema::hasColumn('pricings', $column)) {
                return;
            }
        }

        $alphardIds = DB::table('cars')
            ->where('slug', 'alphard-g')
            ->orWhere('name', 'Alphard G')
            ->pluck('id');

        foreach ($alphardIds as $carId) {
            $values = [
                'daily_price' => null,
                'weekly_price' => null,
                'monthly_price' => 45000000,
                'updated_at' => now(),
            ];
            $pricingExists = DB::table('pricings')->where('car_id', $carId)->exists();
            if ($pricingExists) {
                DB::table('pricings')->where('car_id', $carId)->update($values);
            } else {
                DB::table('pricings')->insert([
                    'car_id' => $carId,
                    ...$values,
                    'created_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Harga harian/mingguan lama tidak dipulihkan: nilai itu memang
        // tidak berlaku untuk Alphard. Rollback tidak mengubah data.
    }
};
