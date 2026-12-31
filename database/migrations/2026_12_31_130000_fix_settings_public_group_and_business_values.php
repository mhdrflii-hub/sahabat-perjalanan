<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Perbaiki group/is_public settings yang dikenal dan isi email/jam
     * operasional bila kosong. Nilai yang sudah diisi admin tidak ditimpa.
     * Pengaturan pembayaran (rekening) tidak publik.
     */
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $known = [
            'whatsapp' => ['group' => 'contact', 'is_public' => true, 'default' => null],
            'business_address' => ['group' => 'contact', 'is_public' => true, 'default' => null],
            'business_email' => ['group' => 'contact', 'is_public' => true, 'default' => 'sahabatperjalanan01@gmail.com'],
            'business_hours' => ['group' => 'contact', 'is_public' => true, 'default' => '09.00–24.00 WIB'],
            'bank_name' => ['group' => 'payment', 'is_public' => false, 'default' => null],
            'bank_account_number' => ['group' => 'payment', 'is_public' => false, 'default' => null],
            'bank_account_holder' => ['group' => 'payment', 'is_public' => false, 'default' => null],
        ];

        foreach ($known as $key => $meta) {
            $row = DB::table('settings')->where('key', $key)->first();

            if ($row === null) {
                if ($meta['default'] !== null) {
                    DB::table('settings')->insert([
                        'key' => $key,
                        'value' => $meta['default'],
                        'group' => $meta['group'],
                        'is_public' => $meta['is_public'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                continue;
            }

            $update = [
                'group' => $meta['group'],
                'is_public' => $meta['is_public'],
                'updated_at' => now(),
            ];

            if ($meta['default'] !== null && ($row->value === null || trim((string) $row->value) === '')) {
                $update['value'] = $meta['default'];
            }

            DB::table('settings')->where('key', $key)->update($update);
        }
    }

    public function down(): void
    {
        // Koreksi data; tidak dibalik otomatis.
    }
};
