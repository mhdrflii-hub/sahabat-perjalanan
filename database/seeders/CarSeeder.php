<?php

namespace Database\Seeders;

use App\Models\Car;
use App\Models\Pricing;
use Illuminate\Database\Seeder;

class CarSeeder extends Seeder
{
    public function run(): void
    {
        $vehicles = [
            ['Avanza Grand AT', 'avanza-grand-at', 400000, 2500000, 7000000],
            ['Yaris AT', 'yaris-at', 450000, 2800000, 7500000],
            ['Brio AT', 'brio-at', 450000, 2800000, 7500000],
            ['HRV AT', 'hrv-at', 500000, 3250000, 8000000],
            ['Raize AT', 'raize-at', 500000, 3250000, 8000000],
            ['Avanza (E) New AT', 'avanza-e-new-at', 500000, 3250000, 8000000],
            ['Avanza (G) New AT', 'avanza-g-new-at', 550000, 3550000, 8500000],
            ['BRV AT', 'brv-at', 550000, 3550000, 8500000],
            ['Expander AT', 'expander-at', 600000, 3900000, 9000000],
            ['Rush AT', 'rush-at', 600000, 3900000, 9000000],
            ['Stargaizer AT', 'stargaizer-at', 650000, 4250000, 9500000],
            ['Reeborn AT', 'reeborn-at', 800000, 5300000, 12500000],
            ['Fortuner TRD AT', 'fortuner-trd-at', 1300000, 8800000, 19500000],
            ['Fortuner GR AT', 'fortuner-gr-at', 1500000, 10200000, 23500000],
            ['Pajero New AT', 'pajero-new-at', 1500000, 10200000, 23500000],
            ['Alphard G', 'alphard-g', null, null, null],
        ];

        foreach ($vehicles as [$name, $slug, $daily, $weekly, $monthly]) {
            $car = Car::query()->firstOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'is_active' => true],
            );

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
