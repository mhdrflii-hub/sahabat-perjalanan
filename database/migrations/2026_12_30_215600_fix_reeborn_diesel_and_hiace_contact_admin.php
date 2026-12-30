<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Koreksi pemilik 30 Des 2026: Reeborn memakai Diesel (bulanan
     * mengikuti Innova Reborn Diesel di hivetrans.id, Rp13,5jt), dan
     * Hiace sama seperti Alphard: hubungi admin dulu, tanpa harga tampil.
     */
    public function up(): void
    {
        if (! Schema::hasTable('cars') || ! Schema::hasTable('pricings')) {
            return;
        }

        $reeborn = DB::table('cars')->where('slug', 'reeborn-at')->first();
        if ($reeborn) {
            DB::table('cars')->where('id', $reeborn->id)->update(['fuel_type' => 'Diesel']);
            DB::table('pricings')->where('car_id', $reeborn->id)->update(['monthly_price' => 13500000]);
        }

        foreach (['fortuner-trd-at', 'fortuner-gr-at', 'pajero-new-at'] as $slug) {
            DB::table('cars')->where('slug', $slug)->update(['fuel_type' => 'Diesel']);
        }

        $hiace = DB::table('cars')->where('slug', 'hiace')->first();
        if ($hiace) {
            DB::table('pricings')->where('car_id', $hiace->id)->update([
                'daily_price' => null,
                'weekly_price' => null,
                'monthly_price' => null,
            ]);
        }
    }

    public function down(): void
    {
        // Koreksi data pemilik; tidak dibalik otomatis.
    }
};
