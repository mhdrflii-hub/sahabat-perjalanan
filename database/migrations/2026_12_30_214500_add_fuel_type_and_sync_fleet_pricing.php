<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah kolom BBM, samakan harga bulanan dengan hivetrans.id
     * (dicek 30 Des 2026), isi spesifikasi kursi/BBM/transmisi, dan
     * tambahkan armada baru. Harga harian/mingguan mobil lama dan
     * ejaan nama lama tidak diubah. Idempotent: aman dijalankan ulang.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('cars', 'fuel_type')) {
            Schema::table('cars', function (Blueprint $table) {
                $table->string('fuel_type', 30)->nullable()->after('transmission');
            });
        }

        // [nama, slug, harian, mingguan, bulanan, kursi, BBM, transmisi, mobil baru]
        // Sigra tidak ada di HiveTrans, bulanan memakai padanan Toyota Calya.
        // Hiace belum ada harga harian/mingguan dari pemilik: null (hubungi admin).
        $fleet = [
            ['Avanza Grand AT', 'avanza-grand-at', 400000, 2500000, 7000000, 7, 'Bensin', 'Matic', false],
            ['Yaris AT', 'yaris-at', 450000, 2800000, 7200000, 5, 'Bensin', 'Matic', false],
            ['Brio AT', 'brio-at', 450000, 2800000, 7500000, 5, 'Bensin', 'Matic', false],
            ['HRV AT', 'hrv-at', 500000, 3250000, 9000000, 5, 'Bensin', 'Matic', false],
            ['Raize AT', 'raize-at', 500000, 3250000, 9500000, 5, 'Bensin', 'Matic', false],
            ['Avanza (E) New AT', 'avanza-e-new-at', 500000, 3250000, 8500000, 7, 'Bensin', 'Matic', false],
            ['Avanza (G) New AT', 'avanza-g-new-at', 550000, 3550000, 8500000, 7, 'Bensin', 'Matic', false],
            ['BRV AT', 'brv-at', 550000, 3550000, 8550000, 7, 'Bensin', 'Matic', false],
            ['Expander AT', 'expander-at', 600000, 3900000, 9000000, 7, 'Bensin', 'Matic', false],
            ['Rush AT', 'rush-at', 600000, 3900000, 10000000, 7, 'Bensin', 'Matic', false],
            ['Stargaizer AT', 'stargaizer-at', 650000, 4250000, 10000000, 7, 'Bensin', 'Matic', false],
            ['Reeborn AT', 'reeborn-at', 800000, 5300000, 12150000, 7, 'Bensin', 'Matic', false],
            ['Fortuner TRD AT', 'fortuner-trd-at', 1300000, 8800000, 18000000, 7, 'Diesel', 'Matic', false],
            ['Fortuner GR AT', 'fortuner-gr-at', 1500000, 10200000, 23000000, 7, 'Diesel', 'Matic', false],
            ['Pajero New AT', 'pajero-new-at', 1500000, 10200000, 22500000, 7, 'Diesel', 'Matic', false],
            ['Alphard G', 'alphard-g', null, null, 45000000, 7, 'Bensin', 'Matic', false],
            ['Sigra', 'sigra', 400000, 2500000, 6000000, 7, 'Bensin', 'Matic', true],
            ['New Agya', 'new-agya', 450000, 2800000, 7000000, 5, 'Bensin', 'Matic', true],
            ['Ertiga Hybrid', 'ertiga-hybrid', 550000, 3500000, 9000000, 7, 'Hybrid', 'Matic', true],
            ['Honda Mobilio', 'honda-mobilio', 450000, 2800000, 8500000, 7, 'Bensin', 'Matic', true],
            ['Veloz', 'veloz', 650000, 3600000, 10000000, 7, 'Bensin', 'Matic', true],
            ['Innova Zenix', 'innova-zenix', 1500000, 9000000, 18000000, 7, 'Hybrid', 'Matic', true],
            ['Camry', 'camry', 1500000, 9000000, 23000000, 5, 'Bensin', 'Matic', true],
            ['Hiace', 'hiace', null, null, 23000000, 15, 'Diesel', 'Manual', true],
        ];

        $now = now();

        foreach ($fleet as [$name, $slug, $daily, $weekly, $monthly, $seats, $fuel, $transmission, $isNew]) {
            $car = DB::table('cars')->where('slug', $slug)->first();

            if ($car === null) {
                $carId = DB::table('cars')->insertGetId([
                    'name' => $name,
                    'slug' => $slug,
                    'is_active' => true,
                    'passenger_capacity' => $seats,
                    'fuel_type' => $fuel,
                    'transmission' => $transmission,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $carId = $car->id;
                DB::table('cars')->where('id', $carId)->update([
                    'passenger_capacity' => $seats,
                    'fuel_type' => $fuel,
                    'transmission' => $transmission,
                    'updated_at' => $now,
                ]);
            }

            $pricing = DB::table('pricings')->where('car_id', $carId)->first();

            if ($pricing === null) {
                DB::table('pricings')->insert([
                    'car_id' => $carId,
                    'daily_price' => $daily,
                    'weekly_price' => $weekly,
                    'monthly_price' => $monthly,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } elseif ($isNew) {
                DB::table('pricings')->where('id', $pricing->id)->update([
                    'daily_price' => $daily,
                    'weekly_price' => $weekly,
                    'monthly_price' => $monthly,
                    'updated_at' => $now,
                ]);
            } else {
                // Mobil lama: hanya bulanan yang disamakan.
                DB::table('pricings')->where('id', $pricing->id)->update([
                    'monthly_price' => $monthly,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cars', 'fuel_type')) {
            Schema::table('cars', function (Blueprint $table) {
                $table->dropColumn('fuel_type');
            });
        }
    }
};
