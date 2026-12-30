<?php

namespace Database\Seeders;

use App\Models\Car;
use App\Models\Pricing;
use Illuminate\Database\Seeder;

class CarSeeder extends Seeder
{
    public function run(): void
    {
        // [nama, slug, harian, mingguan, bulanan, kursi, BBM, transmisi]
        // Harga bulanan mengikuti hivetrans.id/sewa-mobil-bulanan (dicek 30 Des 2026).
        // Sigra tidak ada di HiveTrans, memakai padanan terdekat Toyota Calya.
        $vehicles = [
            ['Avanza Grand AT', 'avanza-grand-at', 400000, 2500000, 7000000, 7, 'Bensin', 'Matic'],
            ['Yaris AT', 'yaris-at', 450000, 2800000, 7200000, 5, 'Bensin', 'Matic'],
            ['Brio AT', 'brio-at', 450000, 2800000, 7500000, 5, 'Bensin', 'Matic'],
            ['HRV AT', 'hrv-at', 500000, 3250000, 9000000, 5, 'Bensin', 'Matic'],
            ['Raize AT', 'raize-at', 500000, 3250000, 9500000, 5, 'Bensin', 'Matic'],
            ['Avanza (E) New AT', 'avanza-e-new-at', 500000, 3250000, 8500000, 7, 'Bensin', 'Matic'],
            ['Avanza (G) New AT', 'avanza-g-new-at', 550000, 3550000, 8500000, 7, 'Bensin', 'Matic'],
            ['BRV AT', 'brv-at', 550000, 3550000, 8550000, 7, 'Bensin', 'Matic'],
            ['Expander AT', 'expander-at', 600000, 3900000, 9000000, 7, 'Bensin', 'Matic'],
            ['Rush AT', 'rush-at', 600000, 3900000, 10000000, 7, 'Bensin', 'Matic'],
            ['Stargaizer AT', 'stargaizer-at', 650000, 4250000, 10000000, 7, 'Bensin', 'Matic'],
            ['Reeborn AT', 'reeborn-at', 800000, 5300000, 12150000, 7, 'Bensin', 'Matic'],
            ['Fortuner TRD AT', 'fortuner-trd-at', 1300000, 8800000, 18000000, 7, 'Diesel', 'Matic'],
            ['Fortuner GR AT', 'fortuner-gr-at', 1500000, 10200000, 23000000, 7, 'Diesel', 'Matic'],
            ['Pajero New AT', 'pajero-new-at', 1500000, 10200000, 22500000, 7, 'Diesel', 'Matic'],
            ['Alphard G', 'alphard-g', null, null, 45000000, 7, 'Bensin', 'Matic'],
            ['Sigra', 'sigra', 400000, 2500000, 6000000, 7, 'Bensin', 'Matic'],
            ['New Agya', 'new-agya', 450000, 2800000, 7000000, 5, 'Bensin', 'Matic'],
            ['Ertiga Hybrid', 'ertiga-hybrid', 550000, 3500000, 9000000, 7, 'Hybrid', 'Matic'],
            ['Honda Mobilio', 'honda-mobilio', 450000, 2800000, 8500000, 7, 'Bensin', 'Matic'],
            ['Veloz', 'veloz', 650000, 3600000, 10000000, 7, 'Bensin', 'Matic'],
            ['Innova Zenix', 'innova-zenix', 1500000, 9000000, 18000000, 7, 'Hybrid', 'Matic'],
            ['Camry', 'camry', 1500000, 9000000, 23000000, 5, 'Bensin', 'Matic'],
            ['Hiace', 'hiace', null, null, 23000000, 15, 'Diesel', 'Manual'],
        ];

        foreach ($vehicles as [$name, $slug, $daily, $weekly, $monthly, $seats, $fuel, $transmission]) {
            $car = Car::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'is_active' => true,
                    'passenger_capacity' => $seats,
                    'fuel_type' => $fuel,
                    'transmission' => $transmission,
                ],
            );

            // Isi spesifikasi yang masih kosong tanpa menimpa editan admin.
            $car->forceFill(array_filter([
                'passenger_capacity' => $car->passenger_capacity ?? $seats,
                'fuel_type' => $car->fuel_type ?? $fuel,
                'transmission' => $car->transmission ?? $transmission,
            ], fn ($value) => $value !== null))->save();

            Pricing::query()->firstOrCreate(
                ['car_id' => $car->id],
                [
                    'daily_price' => $daily,
                    'weekly_price' => $weekly,
                    'monthly_price' => $monthly,
                ],
            );
        }
    }
}
