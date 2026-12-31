<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('categories') || ! Schema::hasTable('cars')) {
            return;
        }

        $map = [
            'City Car' => ['yaris-at', 'brio-at', 'raize-at', 'new-agya'],
            'MPV Keluarga' => ['avanza-grand-at', 'avanza-e-new-at', 'avanza-g-new-at', 'brv-at', 'expander-at', 'stargaizer-at', 'reeborn-at', 'sigra', 'ertiga-hybrid', 'honda-mobilio', 'veloz'],
            'SUV' => ['hrv-at', 'rush-at', 'fortuner-trd-at', 'fortuner-gr-at', 'pajero-new-at'],
            'Premium' => ['alphard-g', 'innova-zenix', 'camry'],
            'Minibus' => ['hiace'],
        ];

        foreach ($map as $name => $slugs) {
            $slug = str($name)->slug()->toString();
            $category = DB::table('categories')
                ->where('slug', $slug)
                ->orWhere('name', $name)
                ->orderByRaw('CASE WHEN slug = ? THEN 0 ELSE 1 END', [$slug])
                ->first();
            $categoryId = $category?->id ?? DB::table('categories')->insertGetId([
                'name' => $name,
                'slug' => $slug,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('cars')->whereIn('slug', $slugs)->update(['category_id' => $categoryId]);
        }
    }

    public function down(): void
    {
        // Kategori armada dipertahankan.
    }
};
