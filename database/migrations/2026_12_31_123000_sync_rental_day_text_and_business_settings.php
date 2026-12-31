<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('rental_requirements')) {
            DB::table('rental_requirements')
                ->where('slug', 'rental-day-calculation')
                ->update([
                    'content' => 'Durasi dihitung dari selisih tanggal pengambilan dan pengembalian: ambil tanggal 1 dan kembali tanggal 2 dihitung 1 hari. Pengambilan dan pengembalian di tanggal yang sama juga dihitung 1 hari.',
                    'updated_at' => now(),
                ]);
        }

        if (Schema::hasTable('settings')) {
            foreach ([
                'business_email' => 'sahabatperjalanan01@gmail.com',
                'business_hours' => '09.00–24.00 WIB',
            ] as $key => $value) {
                $exists = DB::table('settings')->where('key', $key)->exists();
                if (! $exists) {
                    DB::table('settings')->insert([
                        'key' => $key,
                        'value' => $value,
                        'group' => 'contact',
                        'is_public' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('settings')
                        ->where('key', $key)
                        ->where(fn ($q) => $q->whereNull('value')->orWhere('value', ''))
                        ->update(['value' => $value, 'updated_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        // Koreksi data; tidak dibalik otomatis.
    }
};
