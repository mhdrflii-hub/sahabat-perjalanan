<?php

namespace Database\Seeders;

use App\Models\Car;
use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    /** @var array<string, list<string>> */
    public const MAP = [
        'City Car' => ['yaris-at', 'brio-at', 'raize-at', 'new-agya'],
        'MPV Keluarga' => ['avanza-grand-at', 'avanza-e-new-at', 'avanza-g-new-at', 'brv-at', 'expander-at', 'stargaizer-at', 'reeborn-at', 'sigra', 'ertiga-hybrid', 'honda-mobilio', 'veloz'],
        'SUV' => ['hrv-at', 'rush-at', 'fortuner-trd-at', 'fortuner-gr-at', 'pajero-new-at'],
        'Premium' => ['alphard-g', 'innova-zenix', 'camry'],
        'Minibus' => ['hiace'],
    ];

    public function run(): void
    {
        foreach (self::MAP as $name => $slugs) {
            $category = Category::query()->firstOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name],
            );
            Car::query()->whereIn('slug', $slugs)->update(['category_id' => $category->id]);
        }
    }
}
